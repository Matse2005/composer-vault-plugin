<?php

declare(strict_types=1);

namespace ComposerVault\Plugin;

use Composer\Plugin\Capability\CommandProvider as CommandProviderCapability;

final class CommandProvider implements CommandProviderCapability
{
    public function getCommands(): array
    {
        return [new LoginCommand, new LogoutCommand];
    }
}
