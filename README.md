# Plesk Server Kit

Creates a site's staging or production instance on a Plesk server from your
local project, using the Plesk REST API. It replaces logging in to Plesk by hand.

`plesk:create-site` does the following:

1. Creates the domain (a new subscription) or the subdomain. The document root
   is `<name>/current/public`, for Deployer (set `PLESK_DOCUMENT_ROOT` to change
   it).
2. For a new subscription, creates the FTP/system user and sets its SSH access
   to `/bin/sh`.
3. Sets the PHP version you pick.
4. Creates the database and its user.
5. Writes the credentials into `.env.staging` or `.env.production`:
   `DB_USERNAME`, `DB_PASSWORD`, `DB_DATABASE` and `DB_HOSTNAME`, plus
   `FTP_USERNAME`/`FTP_PASSWORD` for a new subscription. Git must ignore the
   file, or the command stops before changing anything. Passwords are not
   printed.
6. If `~/.ssh/config` has no Host for the site, generates `~/.ssh/<alias>`,
   installs the public key on the server (once, even on a re-run) and adds the
   Host entry, with the server's IP as `Hostname`.
7. Sets `hostname` and `deploy_path` for the environment in `host_inventory.yaml`
   (set `PLESK_HOST_INVENTORY` to use another file).

Staging is always a subdomain. Production asks whether to make a domain or a
subdomain. The database dump and import are not included.

If a step fails, the command offers to remove what that run created in Plesk
(the domain, database and database user), newest first. Something that already
existed before the run is never removed.

## Setup

Requires the `class_kit` package. Install this package into the site:

```bash
public/concrete/bin/concrete c5:package:install plesk_server_kit
```

Install and upgrade add any missing keys, with blank values, to the site's
`.env` and `.env.dist`, along with a commented-out example server block.
Existing lines are never changed. Fill the values in `.env`. They are never
stored in the database.

```dotenv
# IPs every new API key is restricted to
PLESK_ALLOWED_IPS=XX.XX.XX.XXX

# Named servers, then the settings for each one (the name in upper case, non-alphanumerics as _)
PLESK_SERVERS=staging2
PLESK_STAGING2_URL=https://server.example.com:8443
PLESK_STAGING2_API_KEY=
# Existing ~/.ssh/config alias for the staging parent subscription
PLESK_STAGING2_SSH_HOST=staging2
# Default parent domain for staging subdomains
PLESK_STAGING2_STAGING_PARENT=

# Optional, defaults shown
PLESK_DOCUMENT_ROOT=current/public
PLESK_HOST_INVENTORY=host_inventory.yaml
```

### Getting an API key

Run this once per server. It asks for the Plesk admin login. The password is
used once and never stored.

```bash
public/concrete/bin/concrete plesk:create-key staging2
```

The command prints the `.env` lines to paste in. The key only works from the
IPs in `PLESK_ALLOWED_IPS`. A key keeps the IP list it was created with, so
after changing `PLESK_ALLOWED_IPS` you need to create new keys.

Without the package, you can create a key by hand with
`POST /api/v2/auth/keys`, using the admin login as Basic auth. Or, as root on
the server, run `plesk bin secret_key --create -ip-address <ip>`.

## Usage

From the site's project root:

```bash
public/concrete/bin/concrete plesk:create-site staging
public/concrete/bin/concrete plesk:create-site production
```

### Dry run

`--dry-run` asks every question and checks Plesk for existing domains and
databases, then shows the plan without changing anything.

### Unattended runs

Every question has an option. Add `-n` (`--no-interaction`) to take the
defaults for anything not given:

```bash
public/concrete/bin/concrete plesk:create-site staging -n --php=8.3 --ssh-alias=staging2
public/concrete/bin/concrete plesk:create-site production -n --type=domain \
    --domain=example.com --owner=admin --php=8.3 --db-name=example_live
```

Options: `--server`, `--type` (domain or subdomain), `--parent`, `--prefix`,
`--domain`, `--owner`, `--plan`, `--ftp-login`, `--php` (a version such as
8.3: its newest FPM handler is used), `--db-name`, `--ssh-alias`,
`--system-user` (needed for a new SSH Host on an existing subscription) and
`--reuse` (carry on with a domain or database that already exists). Without
`--reuse`, `-n` stops when one exists.

### Listing and removing instances

```bash
public/concrete/bin/concrete plesk:list
public/concrete/bin/concrete plesk:destroy staging
public/concrete/bin/concrete plesk:status staging
public/concrete/bin/concrete plesk:status staging suspended
```

`plesk:list` shows each environment's domain (from `deploy_path` in the
inventory), the server it is on, its Plesk status and its database (from
`.env.<environment>`).

`plesk:status` shows the environment's Plesk status, or sets it to `active`,
`suspended` or `disabled`. Suspending or disabling stops the domain being served
and asks first (`--yes` skips the question). Setting it back to `active` doesn't
ask.

`plesk:destroy` deletes the environment's database, then its domain. For a
subscription, Plesk also deletes all its files, mail and other databases. You
must type the domain name to confirm. `.env.<environment>`, `~/.ssh/config` and
the inventory are left unchanged.

## Requirements

- PHP 8.4 or later.
- Composer.
- Node.js and npm, used by the Composer post-install script and JavaScript
  formatting commands.
- Access to the private Composer registry at
  `https://packages.limegreentangerine.net` to install private dependencies.

The package requires `limegreentangerine/class_kit` and uses Concrete CMS 9.2
and PHPUnit 11 for development. `ssh-keygen` must be on the PATH.

## Install

```bash
composer install
```

Composer runs `npm install` after installation. If you need to authenticate to
the private registry, configure Composer to send the Cloudflare Access service
token headers for `packages.limegreentangerine.net`:

- `CF-ACCESS-CLIENT-ID` -> Cloudflare Access service-token client ID.
- `CF-ACCESS-CLIENT-SECRET` -> matching client secret.

Keep these credentials private; do not commit them to the repository.

## Development commands

Run these commands from the repository root:

| Command                                             | Purpose                                                              |
| --------------------------------------------------- | -------------------------------------------------------------------- |
| `composer test`                                     | Run PHPUnit tests.                                                   |
| `composer test-coverage`                            | Run PHPUnit and print a coverage report.                             |
| `composer typecheck`                                | Run PHPStan using `phpstan.neon`. Fails when PHPStan reports errors. |
| `composer format:check`                             | Check PHP and JavaScript formatting.                                 |
| `composer format`                                   | Format PHP and JavaScript files.                                     |
| `composer format:php:check` / `composer format:php` | Check or format PHP files with PHP-CS-Fixer.                         |
| `composer format:js:check` / `composer format:js`   | Check or format files with Prettier.                                 |

PHPStan analyzes `src` and `tests` at level 4, with bootstrap configuration
from `phpstan-bootstrap.php`. If you add package directories, update the
`paths` in `phpstan.neon` and the directories in `.php-cs-fixer.dist.php` so
they are included in analysis and formatting.

## GitHub Actions

- **CodeStandards** runs formatting checks and PHPStan on pushes and pull
  requests.
- **SystemTests** runs PHPUnit on pull requests.

Both workflows install dependencies from the private Composer registry. Add
these **repository secrets** under **Settings > Secrets and variables >
Actions** so the workflows can authenticate:

- `CF_ACCESS_CLIENT_ID` -> Cloudflare Access service-token client ID.
- `CF_ACCESS_CLIENT_SECRET` -> matching client secret.
