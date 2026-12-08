<?php

declare(strict_types=1);

namespace ComposerVault\Plugin;

use RuntimeException;

/**
 * An answer of the vault to a device login call that carries an error code of RFC 8628, such as
 * authorization_pending. It is not a failure while the developer has not approved yet.
 */
final class DeviceError extends RuntimeException
{
    public function __construct(public readonly string $errorCode)
    {
        parent::__construct($errorCode);
    }
}
