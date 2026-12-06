<?php

declare(strict_types=1);

namespace ComposerVault\Plugin;

use Composer\Command\BaseCommand;
use Composer\Factory;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * composer vault:login --project=<slug> --url=<vault url>
 *
 * Stores the token of one project in .composer-vault/vault.env in the project folder and keeps that folder out of
 * git. The token is asked for on the terminal, or taken from COMPOSER_VAULT_TOKEN, and never from an argument.
 */
final class LoginCommand extends BaseCommand
{
    protected function configure(): void
    {
        $this->setName('vault:login')
            ->setDescription('Store the vault token of a project in the project folder')
            ->addOption('url', null, InputOption::VALUE_REQUIRED, 'The URL of the vault')
            ->addOption('project', null, InputOption::VALUE_REQUIRED, 'The slug of the project')
            ->addOption('path', null, InputOption::VALUE_REQUIRED, 'The project folder, default the current folder');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = $this->getIO();
        $folder = rtrim((string) ($input->getOption('path') ?: getcwd()), '/\\');

        if (! is_dir($folder)) {
            $io->writeError(sprintf('<error>%s does not exist.</error>', $folder));

            return 1;
        }

        $token = (string) getenv('COMPOSER_VAULT_TOKEN');

        if ($token === '') {
            if (! $io->isInteractive()) {
                $io->writeError('<error>There is no terminal to ask for the token. Set COMPOSER_VAULT_TOKEN instead.</error>');

                return 1;
            }

            $token = (string) $io->askAndHideAnswer(sprintf('Vault token for %s: ', $input->getOption('project')));
        }

        try {
            $connection = new Connection((string) $input->getOption('url'), (string) $input->getOption('project'), trim($token));
            $http = Factory::createHttpDownloader($io, Factory::createConfig($io));
            (new VaultClient($http))->fetchAuth($connection);
        } catch (VaultException $exception) {
            $io->writeError('<error>'.$exception->getMessage().'</error>');

            return 1;
        }

        $directory = $folder.DIRECTORY_SEPARATOR.Connection::FOLDER;
        $this->makePrivateDirectory($directory);
        file_put_contents($directory.DIRECTORY_SEPARATOR.'.gitignore', "*\n");

        $file = $directory.DIRECTORY_SEPARATOR.Connection::FILE;
        file_put_contents($file, implode("\n", [
            'COMPOSER_VAULT_URL='.$connection->url,
            'COMPOSER_VAULT_PROJECT='.$connection->project,
            'COMPOSER_VAULT_TOKEN='.$connection->token,
        ])."\n");
        @chmod($file, 0600);

        $this->ignoreFolder($folder, $io);

        $io->write(sprintf('Token stored in %s. Composer now loads the credentials of %s from the vault.', $file, $connection->project));

        return 0;
    }

    private function makePrivateDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
            mkdir($directory, 0700, true);
        }

        @chmod($directory, 0700);

        if (PHP_OS_FAMILY === 'Windows') {
            $account = (string) getenv('USERDOMAIN').'\\'.(string) getenv('USERNAME');
            @exec(sprintf('icacls %s /inheritance:r /grant:r %s 2>&1', escapeshellarg($directory), escapeshellarg($account.':(OI)(CI)F')));
        }
    }

    private function ignoreFolder(string $folder, \Composer\IO\IOInterface $io): void
    {
        $gitignore = $folder.DIRECTORY_SEPARATOR.'.gitignore';
        $line = '/'.Connection::FOLDER.'/';
        $existing = is_file($gitignore) ? (string) file_get_contents($gitignore) : '';

        if (in_array($line, preg_split('/\R/', $existing) ?: [], true)) {
            return;
        }

        $prefix = $existing !== '' && ! str_ends_with($existing, "\n") ? "\n" : '';
        file_put_contents($gitignore, $prefix.$line."\n", FILE_APPEND);
        $io->write(sprintf('Added %s to %s', $line, $gitignore));
    }
}
