# Changelog

Notable changes to this project are documented here.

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
