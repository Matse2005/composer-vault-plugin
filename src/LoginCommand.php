<?php

declare(strict_types=1);

namespace ComposerVault\Plugin;

use Composer\Command\BaseCommand;
use Composer\Factory;
use Composer\IO\IOInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * composer vault:login --project=<slug> --url=<vault url>
 *
 * Logs in at the vault and stores the result in .composer-vault/vault.env in the project folder, and keeps that
 * folder out of git. By default the login happens in the browser: the command shows a code, the developer approves it
 * where they are signed in to the vault, and the session ends after a fixed number of days. For a server there is a
 * token that an admin made. It is taken from COMPOSER_VAULT_TOKEN or asked for with --manual, never from an argument.
 *
 * Without --url and --project the values of the existing vault.env are used, so logging in again is one command.
 */
final class LoginCommand extends BaseCommand
{
    protected function configure(): void
    {
        $this->setName('vault:login')
            ->setDescription('Log in at the vault and store the connection of a project in the project folder')
            ->addOption('url', null, InputOption::VALUE_REQUIRED, 'The URL of the vault')
            ->addOption('project', null, InputOption::VALUE_REQUIRED, 'The slug of the project')
            ->addOption('path', null, InputOption::VALUE_REQUIRED, 'The project folder, default the current folder')
            ->addOption('manual', null, InputOption::VALUE_NONE, 'Type in a token of a server instead of logging in with the browser')
            ->addOption('no-browser', null, InputOption::VALUE_NONE, 'Only show the address, do not open the browser');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = $this->getIO();
        $folder = rtrim((string) ($input->getOption('path') ?: getcwd()), '/\\');

        if (! is_dir($folder)) {
            $io->writeError(sprintf('<error>%s does not exist.</error>', $folder));

            return 1;
        }

        $existing = [];
        $existingFile = Connection::findFile($folder);

        if ($existingFile !== null) {
            $existing = Connection::readValues($existingFile);
        }

        $named = ProjectConfig::read($folder);

        $url = (string) ($input->getOption('url') ?: ($existing['COMPOSER_VAULT_URL'] ?? $named['url'] ?? ''));
        $project = (string) ($input->getOption('project') ?: ($existing['COMPOSER_VAULT_PROJECT'] ?? $named['project'] ?? ''));

        if ($url === '' || $project === '') {
            $io->writeError('<error>Pass --url and --project, or add them to the extra of composer.json: "composer-vault": {"url": "...", "project": "..."}.</error>');

            return 1;
        }

        try {
            $http = Factory::createHttpDownloader($io, Factory::createConfig($io));

            $token = (string) getenv('COMPOSER_VAULT_TOKEN');
            $expiresAt = '';

            if ($token === '' && ! $input->getOption('manual')) {
                $this->assertConnectable($url, $project);

                $session = (new DeviceLogin($http, $io))->run($url, $project, $this->machineName(), ! $input->getOption('no-browser') && $io->isInteractive());
                $token = $session['token'];
                $expiresAt = $session['expires_at'];
            } elseif ($token === '') {
                if (! $io->isInteractive()) {
                    $io->writeError('<error>There is no terminal to ask for the token. Set COMPOSER_VAULT_TOKEN instead.</error>');

                    return 1;
                }

                $token = (string) $io->askAndHideAnswer(sprintf('Vault token for %s: ', $project));
            }

            $connection = new Connection($url, $project, trim($token), $expiresAt);
            (new VaultClient($http))->fetchAuth($connection);
        } catch (VaultException $exception) {
            $io->writeError('<error>'.$exception->getMessage().'</error>');

            return 1;
        }

        $this->store($folder, $connection);
        $this->ignoreFolder($folder, $io);

        $io->write(sprintf('Logged in. Composer now loads the credentials of %s from the vault.', $connection->project));

        if ($connection->expiresAt !== null) {
            $io->write(sprintf('The session ends on %s. Run composer vault:login again then.', $connection->expiresAt->format('Y-m-d')));
        }

        return 0;
    }

    /**
     * Check the address and the slug before the vault is called, with the same rules as a stored connection.
     */
    private function assertConnectable(string $url, string $project): void
    {
        new Connection($url, $project, 'cv_'.str_repeat('a', 40));
    }

    private function machineName(): string
    {
        $host = (string) gethostname();
        $user = (string) (getenv('USERNAME') ?: getenv('USER') ?: '');

        return trim(($user !== '' ? $user.'@' : '').($host !== '' ? $host : 'this machine'));
    }

    private function store(string $folder, Connection $connection): void
    {
        $directory = $folder.DIRECTORY_SEPARATOR.Connection::FOLDER;
        $this->makePrivateDirectory($directory);
        file_put_contents($directory.DIRECTORY_SEPARATOR.'.gitignore', "*\n");

        $lines = [
            'COMPOSER_VAULT_URL='.$connection->url,
            'COMPOSER_VAULT_PROJECT='.$connection->project,
            'COMPOSER_VAULT_TOKEN='.$connection->token,
        ];

        if ($connection->expiresAt !== null) {
            $lines[] = 'COMPOSER_VAULT_EXPIRES_AT='.$connection->expiresAt->format(DATE_ATOM);
        }

        $file = $directory.DIRECTORY_SEPARATOR.Connection::FILE;
        file_put_contents($file, implode("\n", $lines)."\n");
        @chmod($file, 0600);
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

    private function ignoreFolder(string $folder, IOInterface $io): void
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
