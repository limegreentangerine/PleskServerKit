# Changelog

Notable changes to this project are documented here.

## 1.1.1 - 2026-12-10

### Changed

- Tidied imports in the Plesk client and `plesk:destroy`. No change in
  behaviour.

## 1.1.0 - 2026-12-10

### Added

- `plesk:create-site --dry-run` shows the plan without changing anything.
- When `plesk:create-site` fails, it offers to remove what that run created in
  Plesk.
- An option for every `plesk:create-site` question, so it runs unattended with
  `-n`.
- `plesk:list` shows the site's instances on each server.
- `plesk:destroy` deletes an instance's database and domain from Plesk, once
  you type the domain name.
- `plesk:status` shows or sets an instance's Plesk status (active, suspended
  or disabled), and `plesk:list` shows it.
- `PLESK_DOCUMENT_ROOT` and `PLESK_HOST_INVENTORY` settings.

### Changed

- Production credentials are written to `.env.production`, not the tracked
  `.env.dist`. The command stops if git does not ignore the env file.
- New `~/.ssh/config` Host entries use the server's IP, two-space indents and
  the options the Plesk servers need.
- Passwords are no longer printed after creating a site.
- API keys are described as "Plesk Server Kit" rather than "LGT local tooling".
- `composer typecheck` fails when PHPStan reports errors.

### Fixed

- Settings are read from the site's `.env`, not a `.env` inside the package.
- Re-running on an existing subscription no longer writes an FTP login and
  SSH user that were never created.
- Re-runs no longer add the SSH key to `authorized_keys` twice.

## 1.0.1 - 2026-12-10

### Changed

- The README's `.env` example uses placeholder values.

## 1.0.0 - 2026-12-10

### Changed

- First stable release. No code changes since 0.0.1.beta002.

## 0.0.1.beta002 - 2026-12-10

### Added

- Console commands to provision a site's staging or production instance on a
  Plesk server and to create IP-restricted Plesk API keys.
- Install and upgrade add any missing Plesk keys, blank, to the site's `.env`
  and `.env.dist`, with a commented-out example server block. Existing lines
  are never changed.
- Database user names are built from the domain's first label plus random
  characters, within MySQL's 32-character limit.

### Changed

- Site creation can be re-run after a failure: it offers to reuse an existing
  domain, database and database user (setting a new password) instead of
  failing.
- Databases are linked to their site in Plesk, not only to the subscription.
- Env files are written with owner-only permissions.

### Fixed

- Choice prompts no longer fail on newer Symfony Console versions.
- Site labels from folder names are made safe for Plesk names.

## 0.0.0

### Added

- Separate GitHub Actions workflows for code standards and system tests.

### Changed

- Code standards checks run on pushes and pull requests; system tests run on
  pull requests.
- Updated Composer dependencies and development tooling for the package
  template.

## 2026-09-25

### Added

- PHPStan static analysis configuration and a Composer command for type checks.
- Cloudflare Access authentication for installing dependencies from the private
  Composer registry.

### Changed

- Updated the template to use the published `limegreentangerine/class_kit`
  Composer package.
- Refined the GitHub Actions workflows and development dependencies.

## 2026-09-15

### Added

- Initial Concrete CMS Composer package template, including Composer
  autoloading, PHPUnit test setup, and a GitHub Actions test workflow.
