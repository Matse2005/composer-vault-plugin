<?php

declare(strict_types=1);

namespace ComposerVault\Plugin;

use DateTimeImmutable;
use Exception;

/**
 * Where to fetch the credentials from and which token to use.
 *
 * The values come from the environment (COMPOSER_VAULT_URL, COMPOSER_VAULT_PROJECT and COMPOSER_VAULT_TOKEN) or from
 * a .composer-vault/vault.env file in the current folder or one of its parents. Looking upwards means a project
 * folder with releases/ and current/ needs one file, whichever release Composer runs in.
 */
final class Connection
{
    public const FOLDER = '.composer-vault';

    public const FILE = 'vault.env';

    /** When the session of a device login ends. A token that was pasted in has no end date here. */
    public readonly ?DateTimeImmutable $expiresAt;

    public function __construct(
        public readonly string $url,
        public readonly string $project,
        public readonly string $token,
        string $expiresAt = '',
    ) {
        try {
            $this->expiresAt = $expiresAt === '' ? null : new DateTimeImmutable($expiresAt);
        } catch (Exception) {
            throw new VaultException('The vault session end date is not a date.');
        }

        if (preg_match('#^https?://[A-Za-z0-9._:/-]+$#', $url) !== 1) {
            throw new VaultException('The vault URL is not a plain http(s) address.');
        }

        if (preg_match('/^[a-z][a-z0-9-]{1,63}$/', $project) !== 1) {
            throw new VaultException('The vault project is not a valid project slug.');
        }

        if (preg_match('/^cv_[A-Za-z0-9]{40}$/', $token) !== 1) {
            throw new VaultException('The vault token is not a vault token.');
        }
    }

    /**
     * @param  array<string, string|false>  $environment
     */
    public static function discover(string $directory, array $environment): ?self
    {
        $url = (string) ($environment['COMPOSER_VAULT_URL'] ?? '');
        $project = (string) ($environment['COMPOSER_VAULT_PROJECT'] ?? '');
        $token = (string) ($environment['COMPOSER_VAULT_TOKEN'] ?? '');

        if ($url !== '' && $project !== '' && $token !== '') {
            return new self($url, $project, $token, (string) ($environment['COMPOSER_VAULT_EXPIRES_AT'] ?? ''));
        }

        $file = self::findFile($directory);

        return $file === null ? null : self::fromFile($file);
    }

    public static function findFile(string $directory): ?string
    {
        $directory = realpath($directory);

        while ($directory !== false) {
            $candidate = $directory.DIRECTORY_SEPARATOR.self::FOLDER.DIRECTORY_SEPARATOR.self::FILE;

            if (is_file($candidate)) {
                return $candidate;
            }

            $parent = dirname($directory);

            if ($parent === $directory) {
                return null;
            }

            $directory = $parent;
        }

        return null;
    }

    public static function fromFile(string $file): self
    {
        $values = self::readValues($file);

        return new self(
            $values['COMPOSER_VAULT_URL'] ?? '',
            $values['COMPOSER_VAULT_PROJECT'] ?? '',
            $values['COMPOSER_VAULT_TOKEN'] ?? '',
            $values['COMPOSER_VAULT_EXPIRES_AT'] ?? '',
        );
    }

    /**
     * The raw KEY=value lines of a vault.env file.
     *
     * @return array<string, string>
     */
    public static function readValues(string $file): array
    {
        $values = [];

        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            [$key, $value] = array_pad(explode('=', $line, 2), 2, '');
            $values[trim($key)] = trim($value);
        }

        return $values;
    }

    public function hasExpired(): bool
    {
        return $this->expiresAt !== null && $this->expiresAt <= new DateTimeImmutable;
    }

    /**
     * The whole days until the session ends, or null when it has no end date.
     */
    public function daysLeft(): ?int
    {
        return $this->expiresAt === null ? null : (int) floor(($this->expiresAt->getTimestamp() - time()) / 86400);
    }

    public function loginCommand(): string
    {
        return sprintf('composer vault:login --project %s --url %s', $this->project, $this->url);
    }

    public function sessionUrl(): string
    {
        return rtrim($this->url, '/').'/api/v1/session';
    }

    public function authUrl(): string
    {
        return rtrim($this->url, '/').'/api/v1/projects/'.rawurlencode($this->project).'/composer-auth';
    }
}
