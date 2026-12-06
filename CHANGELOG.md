# Changelog

## [Unreleased]

### Added

- Load the Composer credentials of a project from Composer Vault before a command runs, without an auth.json.
- `composer vault:login` stores the token of a project in `.composer-vault/vault.env` and keeps it out of git.
