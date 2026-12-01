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
- installs and enables the systemd user timer that runs the Laravel scheduler
  (see [Scheduler](#scheduler)).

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

Hostsharing's system defaults are too tight for StuFiS: uploads cap out at 2 MB and there is no
opcache. The per-domain `php.ini` in the domain's fastcgi directory is the only one an instance
can write. StuFiS keeps the version it expects in the repository as `bin/php.ini.example`
(upload limits, `memory_limit`, execution time, `max_input_vars`, opcache and hardening, every
value commented with why it is set).

`bin/stufis-php-ini` installs it as `~/doms/<domain>/fastcgi-ssl/php.ini` (and
`fastcgi/php.ini`, if present) for every domain whose `htdocs-ssl` points at this checkout's
`public/`, keeps an overwritten file as `php.ini.bak-<timestamp>`, and restarts the PHP
processes when something changed (a FastCGI process keeps the configuration it started with for
its whole lifetime). `stufis-setup` and `stufis-update` run it too, so the file follows the
code. Change settings in `bin/php.ini.example`, not in the installed copy.

This configures the **web** requests only. `artisan`, `composer` and `stufis-update` run
through the CLI binary, which reads `/etc/php/8.4/cli/php.ini`; `php8.4 -i` on the shell
therefore does not show these values.

### Upload limits

Receipts (Belege) are archived unchanged, so they should not have to be compressed before
upload. The limit that binds is the smallest of:

| Limit | Where | Recommended |
|---|---|---|
| `upload_max_filesize` | PHP, one file (`bin/php.ini.example`) | `40M` |
| `post_max_size` | PHP, one whole submit (all receipts saved at once); **must be larger than `upload_max_filesize`**, or it becomes the per-file limit (`bin/php.ini.example`) | `100M` |
| Web server request body (`LimitRequestBody` on Apache, `client_max_body_size` on nginx) | web server | at least `post_max_size` |
| `expense.receipt.max_size_mb` | admin settings („Maximale Größe eines Belegs“) | 12 MB (default), at most 40 |

PHP is opened up to the application's hard cap, so the per-instance limit for receipts is the
admin setting alone; the hint at the receipt upload field shows the limit the web PHP actually
applies. If the web server limit is lower than `post_max_size`, uploads fail before PHP sees
them and users get the server's plain error page instead of StuFiS' message.

Before raising the receipt setting above 12 MB, open the Belege-PDF of an Abrechnung with a few
large receipts: it is built on demand by pdflatex with a 60 s timeout per run, and PHP holds all
receipts of the Abrechnung in memory while building it (`memory_limit`).

Budget for disk and backup space accordingly: receipts are stored on the filesystem
(`storage/`), one per Beleg.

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

## Scheduler

Recurring jobs (e.g. activating a Nachtragshaushaltsplan on its activation date) are
defined in `routes/console.php` and started by Laravel's scheduler. On Hostsharing
it runs from a **systemd user timer** (there is user-level systemd, no system-wide
units): every minute it runs `bin/artisan schedule:run` in the checkout.
`bin/stufis-setup` and `bin/stufis-update` install and enable it, so there is
nothing to do by hand; instances set up before v4.5.0 get it with their next update.

The units are `stufis-scheduler.service` and `stufis-scheduler.timer` in
`~/.config/systemd/user/`, with the checkout path written into them. User units only keep running after logout with *lingering* enabled; the scripts
enable it and warn if they cannot.

Check that it runs:

```bash
systemctl --user list-timers stufis-scheduler.timer   # next/last trigger
journalctl --user -u stufis-scheduler -n 20          # one status line per minute
artisan schedule:list                                # what is scheduled when
loginctl show-user "$USER" -p Linger                 # must say Linger=yes
```

The journal holds one line per run - "No scheduled commands are ready to run", or
`Running [...] DONE`/`FAIL` for each due job - and journald rotates it by itself.
The jobs' own output is discarded; they log failures to `storage/logs` (see
[Logging](#logging)). If the setup warns that the timer could not be enabled, check
`systemctl --user status`: user systemd needs a login session (`XDG_RUNTIME_DIR`),
so run the scripts from a regular SSH login.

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
it is worth re-running that command by hand now and then.

Use `stufis-rebuild` to re-warm the production caches and rebuild assets without
pulling or reinstalling dependencies (e.g. after a local config change).

Use `stufis-php-ini` to (re)install `bin/php.ini.example` as the domain's FastCGI `php.ini`
on its own; `stufis-setup` and `stufis-update` already do this.

To deploy across several instances at once instead of one at a time, see
[fleet-deployment.md](fleet-deployment.md).
