<?php

declare(strict_types=1);

namespace ComposerVault\Plugin;

use Composer\Composer;
use Composer\EventDispatcher\EventSubscriberInterface;
use Composer\IO\BaseIO;
use Composer\IO\IOInterface;
use Composer\Plugin\Capability\CommandProvider as CommandProviderCapability;
use Composer\Plugin\Capable;
use Composer\Plugin\PluginEvents;
use Composer\Plugin\PluginInterface;
use Composer\Plugin\PreCommandRunEvent;
use Composer\Plugin\PreFileDownloadEvent;

/**
 * Loads the credentials of the project from the vault before a command runs, as if they were in an auth.json.
 * Nothing is written to disk: the credentials only live in the memory of the Composer process.
 *
 * Installed per project, the plugin is not there yet when the first install of a fresh clone starts. Composer installs
 * plugins first and activates them before it downloads anything else, so the credentials are also loaded just before
 * the first download of such a run.
 */
final class Plugin implements Capable, EventSubscriberInterface, PluginInterface
{
    /** Commands that never contact a private repository. */
    private const WITHOUT_CREDENTIALS = [
        'about', 'archive', 'cc', 'clear-cache', 'clearcache', 'config', 'diagnose', 'dump-autoload', 'dumpautoload',
        'du', 'exec', 'global', 'help', 'init', 'list', 'run', 'run-script', 'self-update', 'selfupdate', 'status',
        'validate', 'vault:login', 'vault:logout',
    ];

    /** From this many days before a login session ends, every command reminds the developer to log in again. */
    private const REMIND_DAYS = 5;

    /**
     * Where the credentials of this run are kept in memory. Some commands, such as require, build a new Composer
     * instance halfway and that instance starts without them, so they are applied again whenever the plugin is
     * activated. Composer can load the plugin class twice, so a static property is not shared between the two.
     */
    private const MEMORY_KEY = 'composer-vault-credentials';

    /** Set once this run has settled the vault: the credentials are loaded, there is nothing to load, or the command skips the vault. */
    private const SETTLED_KEY = 'composer-vault-settled';

    private Composer $composer;

    private IOInterface $io;

    /** True while the vault is being called, because that call is a download itself. */
    private bool $loading = false;

    public function activate(Composer $composer, IOInterface $io): void
    {
        $this->composer = $composer;
        $this->io = $io;

        if (isset($GLOBALS[self::MEMORY_KEY])) {
            $this->apply($GLOBALS[self::MEMORY_KEY]);
        }
    }

    public function deactivate(Composer $composer, IOInterface $io): void
    {
    }

    public function uninstall(Composer $composer, IOInterface $io): void
    {
    }

    /**
     * @return array<string, string>
     */
    public static function getSubscribedEvents(): array
    {
        return [
            PluginEvents::PRE_COMMAND_RUN => 'loadCredentials',
            PluginEvents::PRE_FILE_DOWNLOAD => 'loadBeforeDownload',
        ];
    }

    /**
     * @return array<class-string, class-string>
     */
    public function getCapabilities(): array
    {
        return [CommandProviderCapability::class => CommandProvider::class];
    }

    /**
     * A vault that is configured but cannot be reached stops the command: running without credentials would only
     * fail later with a less clear error.
     */
    public function loadCredentials(PreCommandRunEvent $event): void
    {
        if (in_array($event->getCommand(), self::WITHOUT_CREDENTIALS, true) || getenv('COMPOSER_VAULT_SKIP') !== false) {
            $GLOBALS[self::SETTLED_KEY] = true;

            return;
        }

        $this->loadOnce();
    }

    /**
     * Covers the run in which this plugin was installed: its activation came after the command started, so no
     * command event reached it. Every other run has settled the vault before the first download.
     */
    public function loadBeforeDownload(PreFileDownloadEvent $event): void
    {
        $this->loadOnce();
    }

    private function loadOnce(): void
    {
        if ($this->loading || ! empty($GLOBALS[self::SETTLED_KEY]) || getenv('COMPOSER_VAULT_SKIP') !== false) {
            return;
        }

        $this->loading = true;

        try {
            $this->load();
        } finally {
            $this->loading = false;
        }
    }

    private function load(): void
    {
        $connection = Connection::discover((string) getcwd(), getenv());

        if ($connection === null) {
            $GLOBALS[self::SETTLED_KEY] = true;
            $this->remindToLogIn();

            return;
        }

        if ($connection->hasExpired()) {
            throw new VaultException(sprintf(
                'Your vault login for %s ended on %s. Log in again with: %s',
                $connection->project,
                $connection->expiresAt?->format('Y-m-d'),
                $connection->loginCommand(),
            ));
        }

        $daysLeft = $connection->daysLeft();

        if ($daysLeft !== null && $daysLeft < self::REMIND_DAYS) {
            $this->io->writeError(sprintf(
                '<warning>Your vault login for %s ends in %d day(s). Log in again with: %s</warning>',
                $connection->project,
                max(0, $daysLeft),
                $connection->loginCommand(),
            ));
        }

        $credentials = (new VaultClient(VaultHttp::downloader($this->composer->getConfig())))->fetchAuth($connection);

        $GLOBALS[self::SETTLED_KEY] = true;

        if ($credentials === []) {
            return;
        }

        $GLOBALS[self::MEMORY_KEY] = $credentials;
        $this->apply($credentials);

        $this->io->writeError(sprintf('<info>Composer Vault: loaded the credentials of %s</info>', $connection->project), true, IOInterface::VERBOSE);
    }

    /**
     * A project that names its vault but has no login on this machine would only fail later with a prompt for a
     * username, so say what to do.
     */
    private function remindToLogIn(): void
    {
        $project = ProjectConfig::read((string) getcwd());

        if ($project === null) {
            return;
        }

        $this->io->writeError(sprintf(
            '<warning>This project uses the vault of %s but you are not logged in. Log in with: composer vault:login</warning>',
            $project['url'],
        ));
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    private function apply(array $credentials): void
    {
        $config = $this->composer->getConfig();
        $config->merge(['config' => $credentials], 'composer-vault');

        if ($this->io instanceof BaseIO) {
            $this->io->loadConfiguration($config);
        }
    }
}
