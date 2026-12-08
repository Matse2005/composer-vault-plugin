# Changelog

## [Unreleased]

## [0.1.0] - 2026-12-08

### Changed

- A login session returns all credentials of the project, not only the ones flagged for developer machines. This is the vault side, the plugin needed no code change. From this version on a caret constraint such as `^0.1` follows new releases.

## [0.0.3] - 2026-12-08

### Added

- `composer vault:login` logs in with the browser (device authorization grant). It shows a code, opens the vault and waits until the developer approves it. The session ends after the number of days that the vault sets, and every command reminds the developer from 5 days before the end and stops with a clear message once it has ended.
- `composer vault:logout` ends the session at the vault and removes the stored connection.
- `vault:login` reuses the values of an existing `vault.env`, so logging in again needs no arguments.

### Changed

- Storing the token of a server now needs `--manual`, or the `COMPOSER_VAULT_TOKEN` variable in a script. Without them `vault:login` starts the browser login.
- The message for a refused token explains that a login session may have ended or been logged out.

## [0.0.2] - 2026-12-08

### Fixed

- Keep the credentials when `composer require` creates a second Composer instance, so Composer no longer asks for a username on hosts the vault knows.
- Give a refused address (403) its own message, separate from a wrong token or project (401, 404).

## [0.0.1]

### Added

- Load the Composer credentials of a project from Composer Vault before a command runs, without an auth.json.
- `composer vault:login` stores the token of a project in `.composer-vault/vault.env` and keeps it out of git.
