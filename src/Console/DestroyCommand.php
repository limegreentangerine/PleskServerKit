<?php

namespace PleskServerKit\Console;

use Throwable;
use RuntimeException;
use PleskServerKit\Project\{EnvFile};

/**
 * Deletes an instance from Plesk: its database (named in .env.<environment>) and its
 * domain (from the Deployer inventory's deploy_path). Local files are left as they are.
 */
class DestroyCommand extends PleskCommand
{
    protected $signature = 'plesk:destroy
        {environment : staging or production}
        {--server= : A server name from PLESK_SERVERS, when the domain is on more than one}';

    protected $description = "Delete this site's staging or production instance from Plesk.";

    public function handle(): int
    {
        try {
            $environment = $this->environment();
            [$server, $plesk, $domain, $existing] = $this->findInstance($environment);

            $dbName = (string) EnvFile::get($this->envFile($environment), 'DB_DATABASE');
            $database = $dbName === '' ? null : (current(array_filter($plesk->databases(), fn(array $db) => $db['name'] === $dbName)) ?: null);

            $this->output->warning(array_filter([
                "This deletes from {$server}:",
                $database === null ? null : "- database {$dbName} and its users",
                "- {$domain} (for a subscription, also all its files, mail and other databases)",
            ]));
            if ($this->output->ask("Type {$domain} to delete it") !== $domain) {
                throw new RuntimeException('Not confirmed, nothing deleted.');
            }

            if ($database !== null) {
                $plesk->deleteDatabase((int) $database['id']);
                $this->output->writeln("Deleted database {$dbName}");
            }
            $plesk->deleteDomain((int) $existing['id']);
            $this->output->success("Deleted {$domain}. .env.{$environment}, ~/.ssh/config and the inventory are unchanged.");
        } catch (Throwable $e) {
            $this->output->error($e->getMessage());

            return static::FAILURE;
        }

        return static::SUCCESS;
    }
}
