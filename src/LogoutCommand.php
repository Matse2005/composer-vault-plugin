<?php

declare(strict_types=1);

namespace ComposerVault\Plugin;

use Composer\Command\BaseCommand;
use Composer\Factory;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * composer vault:logout
 *
 * Ends the login session of this machine at the vault and removes the stored connection. A token of a server is not
 * revoked here, only the session of a developer, so the file is then left alone.
 */
final class LogoutCommand extends BaseCommand
{
    protected function configure(): void
    {
        $this->setName('vault:logout')
            ->setDescription('Log out at the vault and remove the stored connection of the project')
            ->addOption('path', null, InputOption::VALUE_REQUIRED, 'The project folder, default the current folder');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = $this->getIO();
        $file = Connection::findFile((string) ($input->getOption('path') ?: getcwd()));

        if ($file === null) {
            $io->write('There is no vault connection here, so there is nothing to log out.');

            return 0;
        }

        try {
            $connection = Connection::fromFile($file);

            if ($connection->expiresAt === null) {
                $io->writeError('<warning>This connection uses a server token, not a login session. It is not removed. Revoke the token in the vault.</warning>');

                return 1;
            }

            $http = Factory::createHttpDownloader($io, Factory::createConfig($io));

            try {
                (new DeviceLogin($http, $io))->logout($connection);
            } catch (VaultException $exception) {
                $io->writeError('<warning>'.$exception->getMessage().'</warning>');
            }
        } catch (VaultException $exception) {
            $io->writeError('<error>'.$exception->getMessage().'</error>');

            return 1;
        }

        unlink($file);

        $io->write('Logged out. The stored connection is removed.');

        return 0;
    }
}
