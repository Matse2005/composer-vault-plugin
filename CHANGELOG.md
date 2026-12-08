# Changelog

## [Unreleased]

## [0.0.2] - 2026-12-08

### Fixed

- Keep the credentials when `composer require` creates a second Composer instance, so Composer no longer asks for a username on hosts the vault knows.
- Give a refused address (403) its own message, separate from a wrong token or project (401, 404).

## [0.0.1]

### Added

- Load the Composer credentials of a project from Composer Vault before a command runs, without an auth.json.
- `composer vault:login` stores the token of a project in `.composer-vault/vault.env` and keeps it out of git.
