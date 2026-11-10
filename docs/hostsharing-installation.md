# StuFiS Installation on Hostsharing.net Servers

Quick guide for installation on hostsharing.net. The whole toolchain setup is
automated by `bin/stufis-setup`; only the hosting bits (domain, database, `.env`)
are manual.

## 1. Account & checkout

1. Add a user account in hs-admin.
2. Optional: Add your ssh key to authorized_keys / use ssh-copy-id
3. log in via ssh

```bash
git clone git@github.com:OpenAdministration/StuFis.git
cd StuFis
```

## 2. Flux Pro credentials

StuFiS depends on the paid Flux UI components, so Composer needs your license.
Add your `auth.json` (from https://fluxui.dev) to the project root **before**
running setup — otherwise `composer install` fails.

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

## 5a. Upload limits

Receipts (Belege) are archived unchanged, so they should not have to be compressed before
upload. The limit that binds is the smallest of:

| Limit | Where | Recommended |
|---|---|---|
| `upload_max_filesize` | PHP, one file (`bin/php.ini.example`) | `40M` |
| `post_max_size` | PHP, one whole submit (all receipts saved at once); **must be larger than `upload_max_filesize`**, or it becomes the per-file limit (`bin/php.ini.example`) | `100M` |
| Web server request body (`LimitRequestBody` on Apache, `client_max_body_size` on nginx) | web server | at least `post_max_size` |
| `expense.receipt.max_size_mb` | admin settings („Maximale Größe eines Belegs“) | 12 MB (default), at most 40 |

The PHP settings for web requests (these limits, `memory_limit` and the hardening options)
live in the repository as `bin/php.ini.example`. `bin/stufis-php-ini` installs it as
`~/doms/<domain>/fastcgi-ssl/php.ini` (and `fastcgi/php.ini`, if present) for every domain whose
`htdocs-ssl` points at this checkout's `public/`, keeps an overwritten file as
`php.ini.bak-<timestamp>`, and restarts the PHP processes when something changed.
`stufis-setup` and `stufis-update` run it too, so the file follows the code. Change settings in
`bin/php.ini.example`, not in the installed copy.

PHP is opened up to the application's hard cap, so the per-instance limit for receipts is the
admin setting alone. `php8.4 -i` on the shell shows the CLI configuration, which does not read
this file; the hint at the receipt upload field shows the limit the web PHP actually applies. Raise `max_execution_time` if large uploads time out. If the web server limit is lower than `post_max_size`, uploads fail before PHP
sees them and users get the server's plain error page instead of StuFiS' message.

Before raising the receipt setting above 12 MB, open the Belege-PDF of an Abrechnung with a few
large receipts: it is built on demand by pdflatex with a 60 s timeout per run, and PHP holds all
receipts of the Abrechnung in memory while building it (`memory_limit`).

Budget for disk and backup space accordingly: receipts are stored on the filesystem
(`storage/`), one per Beleg.

## 6. Finish

Import your Budgetplan and everything should work :)

Optional: add a bank for the bank-import feature.

## Updating later

From the project directory (`bin/` is on your `PATH` after step 3):

```bash
stufis-update            # update the current branch (fast-forward), then rebuild
stufis-update v4.4.0     # deploy a specific release tag (recommended, reproducible)
stufis-update main       # or switch to a branch and follow its tip
```

Each run goes into maintenance mode, backs up, fetches, self-updates the
toolchain, migrates and rebuilds. Deploying a **tag** pins the instance to that
exact release (detached HEAD); pass the next release tag to move it forward.

Use `stufis-rebuild` to re-warm the production caches and rebuild assets without
pulling or reinstalling dependencies (e.g. after a local config change).

Use `stufis-php-ini` to (re)install `bin/php.ini.example` as the domain's FastCGI `php.ini`
on its own; `stufis-setup` and `stufis-update` already do this.
