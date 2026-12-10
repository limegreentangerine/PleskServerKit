<?php

namespace PleskServerKit\Console;

use Throwable;
use PleskServerKit\Config\ServerConfig;
use PleskServerKit\Project\{EnvFile, HostInventory};

/**
 * Shows where this site's staging and production instances are: the domain from the
 * Deployer inventory's deploy_path, the database from .env.<environment>, found on each server.
 */
class ListCommand extends PleskCommand
{
    protected $signature = 'plesk:list';

    protected $description = "List this site's instances on the Plesk servers.";

    public function handle(): int
    {
        $config = new ServerConfig();
        $inventory = $this->projectRoot() . '/' . $config->hostInventory();
        $rows = [];

        foreach (['staging', 'production'] as $environment) {
            try {
                $domain = basename((string) HostInventory::get($inventory, $environment, 'deploy_path'));
            } catch (Throwable $e) {
                $rows[] = [$environment, $e->getMessage(), '', '', ''];

                continue;
            }
            $database = (string) EnvFile::get($this->envFile($environment), 'DB_DATABASE');
            if ($domain === '' || $domain === '~') {
                $rows[] = [$environment, 'not set up (no deploy_path)', '', '', ''];

                continue;
            }

            $found = false;
            foreach ($config->servers() as $server) {
                try {
                    $plesk = $this->plesk($config, $server);
                    if (($existing = $plesk->findDomain($domain)) === null) {
                        continue;
                    }
                    $status = $plesk->domainStatus((int) $existing['id'])['status'];
                    $hasDb = $database !== '' && array_filter($plesk->databases(), fn(array $db) => $db['name'] === $database) !== [];
                    $rows[] = [$environment, $domain, $server, $status, $database === '' ? '-' : $database . ($hasDb ? '' : ' (missing)')];
                    $found = true;
                } catch (Throwable $e) {
                    $this->output->warning("{$server}: " . $e->getMessage());
                }
            }
            if (!$found) {
                $rows[] = [$environment, $domain, 'not found on any server', '', $database ?: '-'];
            }
        }

        $this->output->table(['Environment', 'Domain', 'Server', 'Status', 'Database'], $rows);

        return static::SUCCESS;
    }
}
