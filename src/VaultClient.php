<?php

declare(strict_types=1);

namespace ComposerVault\Plugin;

use Composer\Downloader\TransportException;
use Composer\Util\HttpDownloader;

final class VaultClient
{
    public function __construct(private readonly HttpDownloader $http)
    {
    }

    /**
     * Fetch the credentials of the project, in the format of the COMPOSER_AUTH variable.
     *
     * @return array<string, mixed>
     */
    public function fetchAuth(Connection $connection): array
    {
        try {
            $response = $this->http->get($connection->authUrl(), [
                'http' => ['header' => ['Authorization: Bearer '.$connection->token]],
            ]);
        } catch (TransportException $exception) {
            throw new VaultException(match ($exception->getStatusCode()) {
                401 => sprintf('The vault refused the token for project %s. If you logged in with vault:login, the session ended or was logged out: run %s again. Otherwise check the token.', $connection->project, $connection->loginCommand()),
                404 => sprintf('The vault does not know project %s for this token. Check the project.', $connection->project),
                403 => sprintf('The vault refused this address for project %s. A server token only works from its allowed addresses, and a local token never works from a production address.', $connection->project),
                429 => 'The vault is limiting requests from this address. Try again in a minute.',
                default => sprintf('Could not fetch the credentials of project %s from %s: %s', $connection->project, $connection->url, $exception->getMessage()),
            }, 0, $exception);
        }

        $credentials = json_decode($response->getBody() ?? '', true);

        if (! is_array($credentials)) {
            throw new VaultException('The vault returned something that is not Composer credentials.');
        }

        return $credentials;
    }
}
