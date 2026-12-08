<?php

declare(strict_types=1);

namespace ComposerVault\Plugin;

use Composer\Config;
use Composer\Factory;
use Composer\IO\NullIO;
use Composer\Util\HttpDownloader;

/**
 * The HTTP client for the calls to the vault. When a server answers 401, Composer asks the person at the terminal for
 * a username and password for that host. That is right for a package repository and wrong here: the vault only takes a
 * token, so a refused token must end in the plugin's own message and not in a prompt that nothing can answer. A client
 * without a terminal does that, and it keeps the proxy and certificate settings of the Composer configuration.
 */
final class VaultHttp
{
    public static function downloader(Config $config): HttpDownloader
    {
        return Factory::createHttpDownloader(new NullIO, $config);
    }
}
