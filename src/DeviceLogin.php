<?php

declare(strict_types=1);

namespace ComposerVault\Plugin;

use Composer\Downloader\TransportException;
use Composer\IO\IOInterface;
use Composer\Util\HttpDownloader;

/**
 * Logs a machine in the way a browser login works (the device authorization grant of RFC 8628). The machine asks the
 * vault for a short code, the developer approves that code in the browser where they are already signed in, and the
 * machine collects a session. The developer never pastes a token, and the vault can end the session at any time.
 */
final class DeviceLogin
{
    public function __construct(
        private readonly HttpDownloader $http,
        private readonly IOInterface $io,
    ) {
    }

    /**
     * @return array{token: string, expires_at: string}
     */
    public function run(string $url, string $project, string $clientName, bool $openBrowser): array
    {
        $base = rtrim($url, '/').'/api/v1/device';

        $start = $this->post($base.'/authorize', ['project' => $project, 'client_name' => $clientName]);

        foreach (['device_code', 'user_code', 'verification_uri', 'verification_uri_complete'] as $key) {
            if (! isset($start[$key]) || ! is_string($start[$key])) {
                throw new VaultException('The vault did not start a login. Is the vault up to date?');
            }
        }

        $interval = max(1, (int) ($start['interval'] ?? 5));
        $deadline = time() + (int) ($start['expires_in'] ?? 600);

        $this->io->write('');
        $this->io->write(sprintf('Open this address in your browser and approve the login of <info>%s</info>:', $project));
        $this->io->write('  '.$start['verification_uri_complete']);
        $this->io->write(sprintf('The code is <info>%s</info>. Only approve it if it matches this terminal.', $start['user_code']));
        $this->io->write('');

        if ($openBrowser) {
            $this->openBrowser($start['verification_uri_complete']);
        }

        $this->io->write('Waiting for you to approve the login...');

        while (time() < $deadline) {
            sleep($interval);

            $error = null;
            $session = [];

            try {
                $session = $this->post($base.'/token', ['device_code' => $start['device_code']]);
            } catch (DeviceError $exception) {
                $error = $exception->errorCode;
            }

            if ($error === null) {
                if (! isset($session['token'], $session['expires_at'])) {
                    throw new VaultException('The vault returned a login without a session.');
                }

                return ['token' => (string) $session['token'], 'expires_at' => (string) $session['expires_at']];
            }

            switch ($error) {
                case 'authorization_pending':
                    break;
                case 'slow_down':
                    $interval += 5;
                    break;
                case 'access_denied':
                    throw new VaultException('The login was refused, or this machine is not allowed to log in to the project. Local sessions never work from a production address.');
                case 'expired_token':
                    throw new VaultException('The login expired. Run the command again.');
                default:
                    throw new VaultException('The vault gave an answer this plugin does not understand: '.$error);
            }
        }

        throw new VaultException('The login was not approved in time. Run the command again.');
    }

    /**
     * Revoke the session of this machine at the vault.
     */
    public function logout(Connection $connection): void
    {
        try {
            $this->http->get($connection->sessionUrl(), [
                'http' => ['method' => 'DELETE', 'header' => ['Authorization: Bearer '.$connection->token, 'Accept: application/json']],
            ]);
        } catch (TransportException $exception) {
            throw new VaultException(match ($exception->getStatusCode()) {
                401 => 'The vault no longer accepts this session. It already ended.',
                403 => 'This is not a login session of a developer, so it was not logged out at the vault. Revoke it in the vault.',
                default => 'The vault could not be reached to log out: '.$exception->getMessage(),
            }, 0, $exception);
        }
    }

    /**
     * @param  array<string, string>  $payload
     * @return array<string, mixed>
     */
    private function post(string $url, array $payload): array
    {
        try {
            $response = $this->http->get($url, [
                'http' => [
                    'method' => 'POST',
                    'header' => ['Content-Type: application/json', 'Accept: application/json'],
                    'content' => json_encode($payload, JSON_THROW_ON_ERROR),
                ],
            ]);
        } catch (TransportException $exception) {
            $body = json_decode((string) $exception->getResponse(), true);

            if ($exception->getStatusCode() === 400 && is_array($body) && is_string($body['error'] ?? null)) {
                throw new DeviceError($body['error']);
            }

            throw new VaultException(match ($exception->getStatusCode()) {
                429 => 'The vault is limiting requests from this address. Try again in a minute.',
                422 => 'The vault refused the login request. Check the project slug.',
                default => sprintf('Could not reach the vault at %s: %s', $url, $exception->getMessage()),
            }, 0, $exception);
        }

        $decoded = json_decode($response->getBody() ?? '', true);

        if (! is_array($decoded)) {
            throw new VaultException('The vault returned something that is not a login answer.');
        }

        return $decoded;
    }

    /**
     * Best effort: the address is printed anyway, so a failure here is not an error.
     */
    private function openBrowser(string $address): void
    {
        if (preg_match('#^https?://[A-Za-z0-9._:/?=&%-]+$#', $address) !== 1 || ! function_exists('exec')) {
            return;
        }

        $argument = escapeshellarg($address);

        $command = match (PHP_OS_FAMILY) {
            'Windows' => 'cmd /c start "" '.$argument,
            'Darwin' => 'open '.$argument,
            default => 'xdg-open '.$argument,
        };

        @exec($command.' > '.(PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null').' 2>&1');
    }
}
