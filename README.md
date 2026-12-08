# Composer Vault plugin

A Composer plugin that loads the credentials of a project from Composer Vault while a command runs. You do not need an auth.json, not locally, not on a server and not in a release folder that gets replaced on every deployment.

The credentials only live in the memory of the Composer process. The plugin never writes them to disk.

## Requirements

- PHP 8.1 or higher
- Composer 2.3 or higher
- A project and an access token in your Composer Vault

## Installation

There are two ways. For a team, install it in the project. For one person on several projects, install it globally.

### In the project (recommended for a team)

```
composer config allow-plugins.matsevh/composer-vault-plugin true
composer require matsevh/composer-vault-plugin
```

Use `require`, not `require-dev`: a server that installs with `--no-dev` would not get the plugin. Commit `composer.json` and `composer.lock`, so everyone uses the same version. Name the vault in the `extra` of `composer.json`. It holds no secret, so it is safe to commit:

```json
"extra": {
    "composer-vault": {
        "url": "https://vault.example.com",
        "project": "shop"
    }
}
```

A new developer clones the project and runs `composer install`. The plugin is installed before the other packages are downloaded, and it loads the credentials of the vault as soon as it is active, so the first install already works for a developer who is logged in. A developer who is not logged in sees a reminder to run `composer vault:login`, which needs no arguments because the vault is named in `composer.json`.

### Globally

```
composer global config allow-plugins.matsevh/composer-vault-plugin true
composer global require matsevh/composer-vault-plugin
```

The plugin does nothing for a project that has no connection to a vault, so other projects on the machine are not affected.

## Logging in on your own machine

Run this in the project folder:

```
composer vault:login --project <slug> --url <vault url>
```

The command shows an address and a code and opens your browser. Check that the code matches the terminal and approve the login in the vault, where you are already signed in. You never paste a token. The command then writes `.composer-vault/vault.env` with restricted permissions and adds `/.composer-vault/` to the `.gitignore` of that folder.

The session lasts a fixed number of days, 30 by default, and then you have to log in again. From 5 days before the end every command reminds you. When it has ended, the command stops and tells you to log in again. Without `--project` and `--url` the command reuses the values of the existing `vault.env`, so logging in again is `composer vault:login`.

A session returns all credentials of the project, and the vault refuses it from the production addresses of the project. You can log a session out in the vault at any time, or on the machine:

```
composer vault:logout
```

Use `--no-browser` to only print the address.

## Connecting a server

A server has no browser, so it uses a server token that an admin made in the vault. Run this in the project folder. On a server with releases, run it in the folder above `releases/`, so every release finds the same token.

```
composer vault:login --project <slug> --url <vault url> --manual
```

The command asks for the token without showing it, checks it against the vault and writes `.composer-vault/vault.env`. In a script, pass the token through the `COMPOSER_VAULT_TOKEN` variable instead, and leave out `--manual`. The command never takes the token as an argument, because arguments end up in the shell history and the process list.

After this, run Composer as usual:

```
composer install
```

The token screen of your vault shows these commands with the project and the address filled in.

## Finding the connection

The plugin looks in two places, in this order:

1. The environment variables `COMPOSER_VAULT_URL`, `COMPOSER_VAULT_PROJECT` and `COMPOSER_VAULT_TOKEN`.
2. The file `.composer-vault/vault.env`, in the current folder or in the nearest parent folder that has one.

It stays silent when it finds no connection. When it finds one and the vault refuses the token or cannot be reached, the command stops with a clear message, so a command that needs private packages never runs half authenticated.

## Commands that skip the vault

These commands never contact a private repository, so the plugin does not call the vault for them: about, archive, cache clearing, config, diagnose, dump-autoload, exec, global, help, init, list, run-script, self-update, status, validate, vault:login and vault:logout. Set `COMPOSER_VAULT_SKIP` to any value to skip the vault for one run.

## Data sent

One request per command, to `<vault url>/api/v1/projects/<slug>/composer-auth`, with the token in an `Authorization: Bearer` header. The vault answers with the credentials in the format of the `COMPOSER_AUTH` variable. The plugin merges them into the running Composer configuration, the same way Composer handles `COMPOSER_AUTH` itself.

The source is in `src/` and is short on purpose, so you can read it before you install it.

Use an https address for the vault. A plain http address only works when Composer is allowed to use insecure connections.

## Troubleshooting

- The vault refused the token: check the token, the project slug and the addresses the token may be used from.
- The vault limits requests: wait a minute and run the command again.
- A machine has no network access to the vault: connect it, or set `COMPOSER_VAULT_SKIP` when the job needs no private packages.

## Development

The repository has no dependencies of its own. The tests workflow validates `composer.json`, checks the syntax on PHP 8.1 to 8.5 and installs the plugin globally on a clean runner. It then checks that a project without a connection is left alone and that an unreachable vault stops the command.

A version tag (`v1.0.0`) starts the release workflow, which publishes a GitHub release with the matching section of `CHANGELOG.md`. Packagist picks up the tag through its webhook.
