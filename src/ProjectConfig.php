<?php

declare(strict_types=1);

namespace ComposerVault\Plugin;

/**
 * The vault of a project, as the project itself names it in the `extra` of its composer.json:
 *
 *     "extra": { "composer-vault": { "url": "https://vault.example.com", "project": "shop" } }
 *
 * It holds no secret, so it can be committed. It only supplies the defaults of `composer vault:login`, so a new
 * developer logs in with no arguments, and tells a developer who is not logged in what to do. The token and the
 * address that a login stored in vault.env are what the plugin uses to fetch credentials, never this file.
 */
final class ProjectConfig
{
    /**
     * @return array{url: string, project: string}|null
     */
    public static function read(string $folder): ?array
    {
        $file = rtrim($folder, '/\\').DIRECTORY_SEPARATOR.'composer.json';

        if (! is_file($file)) {
            return null;
        }

        $json = json_decode((string) file_get_contents($file), true);
        $config = is_array($json) ? ($json['extra']['composer-vault'] ?? null) : null;

        if (! is_array($config) || ! is_string($config['url'] ?? null) || ! is_string($config['project'] ?? null)) {
            return null;
        }

        return ['url' => $config['url'], 'project' => $config['project']];
    }
}
