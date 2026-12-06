<?php

declare(strict_types=1);

namespace ComposerVault\Plugin;

use RuntimeException;

/**
 * A problem with the connection to the vault. The message is meant for the person running Composer.
 */
final class VaultException extends RuntimeException
{
}
