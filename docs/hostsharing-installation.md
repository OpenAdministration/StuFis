# StuFiS Installation on Hostsharing.net Servers

Quick guide for installation on hostsharing.net. The whole toolchain setup is
automated by `bin/stufis-setup`; only the hosting bits (domain, database, `.env`)
are manual.

## 1. Account & checkout

1. Add a user account in hs-admin.
2. Optional: Add your ssh key to authorized_keys / use ssh-copy-id
3. log in via ssh

```bash
git clone https://github.com/OpenAdministration/StuFis.git
cd StuFis
```

Clone over **HTTPS**, not SSH. StuFiS is a public repository, so fetching needs no
credentials at all — which is what lets an unattended deployment work. An SSH
remote would require either agent forwarding (impossible for an automated deploy,
see below) or a deploy key per instance to manage. Instances only ever fetch;
nothing deploys *from* them.

Existing instances still on an SSH remote can be switched in place:

```bash
git remote set-url origin https://github.com/OpenAdministration/StuFis.git
```

## 2. Flux Pro credentials

StuFiS depends on the paid Flux UI components, so Composer needs your license.
Add your `auth.json` (from https://fluxui.dev) to the project root **before**
running setup — otherwise `composer install` fails.

Add a GitHub token to the same file while you are there:

```json
{
  "http-basic":   { "composer.fluxui.dev": { "username": "...", "password": "..." } },
  "github-oauth": { "github.com": "<token>" }
}
```

Composer fetches over a hundred GitHub-hosted packages, and unauthenticated
requests are capped at 60/hour **per IP** — an IP you share with other Hostsharing
customers. Without a token, `composer install` fails intermittently for reasons
that have nothing to do with your instance. A classic PAT with **no scopes**
selected is enough: the repository is public, so the token only needs to raise
the rate limit, not grant access. `auth.json` is gitignored; never commit it, and
do not pass the token through `stufis-fleet exec`, which would record it in the
deploy logs.

## 3. Run the setup script

```bash
bash bin/stufis-setup
```

This installs and builds everything:

- downloads `composer.phar`, installs nvm + Node 22 (with npm),
- runs `composer install --no-dev` and `npm ci`,
- builds the frontend assets (`npm run build`),
- writes a managed block to `~/.bash_profile`: nvm autoload, `bin/` on `PATH`,
  and the `php` → `php8.4`, `composer` and `artisan` aliases.

Pick up the new aliases and `PATH` in your current shell:

```bash
source ~/.bash_profile
```

`bin/stufis-setup` is idempotent — re-run it any time to refresh the toolchain.

## 4. Hosting configuration (manual)

- Add the domain in hs-admin. If it is not in use yet, make sure
  `<realmname>.stufis.de` exists for forwarding.
- Add a database in hs-admin.
- Add the client in StuMV.
- Edit `.env` with the domain, database and IdP/StuMV settings, then:

```bash
artisan key:generate
artisan migrate
```

(`artisan` is the alias from step 3 → `php8.4 artisan`.)

## 5. Point the webspace at public/

```bash
rm -r subs*
rm -r htdocs-ssl
ln -s ~/StuFis/public/ htdocs-ssl
```

In hs-admin set the default PHP to `/usr/lib/cgi-bin/php8.4`, options
`fastcgi, letsencrypt`, no valid subdomains.

## 6. PHP configuration

Hostsharing's system defaults are too tight for StuFiS — uploads cap out at 2 MB
and there is no opcache. The per-domain override is the only php.ini an instance
can write, and `bin/templates/php.ini` is the version StuFiS expects:

```bash
artisan stufis:php-ini --restart
```

This copies the template into `fastcgi/` and `fastcgi-ssl/` of every domain whose
document root points at this checkout, backing up anything that was there before.
Run it again after any update that changed the template — `--dry-run` shows what
would change, `--domain=<domain>` targets one domain on a multi-domain webspace,
and `--all` covers every domain regardless of what it serves.

`--restart` is what makes the settings live: a FastCGI process keeps the
configuration it started with for its whole lifetime, so without it nothing
changes until the running processes are replaced (`pkill -u "$USER" '^php'`).
In-flight requests are dropped, so do it at a quiet moment. The same is worth
doing after a deployment, since long-lived processes also carry an opcache and a
realpath cache filled from the previous release.

Read `bin/templates/php.ini` before editing it — every value is commented with
why it is set the way it is.

## 7. Finish

Import your Budgetplan and everything should work :)

The banks available for the FinTS bank import come from the synced bank list, which
`stufis-update` fills on every deployment — nothing to add by hand (see *Updating
later* below).

## Sessions

Set in `.env`:

```dotenv
SESSION_ENCRYPT=true
```

With the default `SESSION_DRIVER=file` a session is a PHP-serialized file under
`storage/framework/sessions/`. During a FinTS dialog it holds the online-banking
PIN and the bank's session state — deliberately, so the password never reaches
the database — and without this setting they sit there in cleartext.

Instances set up before v4.4.4 have `SESSION_ENCRYPT=false` pinned in their `.env`
and must be switched by hand. Turning it on invalidates every open session, so
everyone has to log in again once and any bank dialog in flight is lost; pick a
quiet moment. Run `stufis-rebuild` afterwards so the config cache picks it up.

## Logging

There is no root access on hostsharing, so no system logrotate. StuFiS rotates
its own log instead: the `daily` channel writes `storage/logs/laravel-<date>.log`
and deletes files older than `LOG_DAILY_DAYS` (default 30, i.e. a month) as it
writes. For
production set in `.env`:

```dotenv
LOG_CHANNEL=daily
LOG_LEVEL=warning
```

`LOG_STACK` only applies when `LOG_CHANNEL=stack`; it defaults to `daily` too,
so either setting rotates. What does not rotate is `single` — instances set up
before v4.4.4 have `LOG_STACK=single` pinned in their `.env` and must be
switched by hand, since an explicit value beats the new default. After
changing `.env` run `stufis-rebuild` so the config cache picks it up, and delete
the leftover unrotated file once:

```bash
rm storage/logs/laravel.log
```

Rotation caps the log directory, it does not make the entries smaller. If the
files are still large, the cause is `LOG_LEVEL=debug` or a recurring exception —
check the newest file before raising `LOG_DAILY_DAYS`.

## Updating later

From the project directory (`bin/` is on your `PATH` after step 3):

```bash
stufis-update            # update the current branch (fast-forward), then rebuild
stufis-update v4.4.0     # deploy a specific release tag (recommended, reproducible)
stufis-update main       # or switch to a branch and follow its tip
```

Each run goes into maintenance mode, backs up, fetches, self-updates the
toolchain, migrates, refreshes the FinTS bank list and rebuilds. Deploying a
**tag** pins the instance to that exact release (detached HEAD); pass the next
release tag to move it forward.

The bank list step is allowed to fail: it fetches from an external source, so a
network problem only prints a warning and keeps the previously synced list
instead of aborting the deployment. If you see that warning, re-run
`php artisan stufis:fints-institutes-update` once the cause is fixed. Banks move
their FinTS endpoints every few weeks, so on an instance that is deployed rarely
it is worth running that command from cron monthly as well.

Use `stufis-rebuild` to re-warm the production caches and rebuild assets without
pulling or reinstalling dependencies (e.g. after a local config change).

To deploy across several instances at once instead of one at a time, see
[fleet-deployment.md](fleet-deployment.md).
