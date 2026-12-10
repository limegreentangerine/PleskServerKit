<?php

namespace PleskServerKit\Config;

use InvalidArgumentException;

/**
 * Named Plesk servers, read from .env:
 * PLESK_SERVERS=staging2,cloud3 then PLESK_<NAME>_URL, _API_KEY, _SSH_HOST, _STAGING_PARENT per server.
 */
class ServerConfig extends Env
{
    /**
     * Keys added to the site's .env files on install/upgrade when missing (see EnvFile::addMissing()).
     */
    public const ENV_TEMPLATE = [
        '# Plesk Server Kit (see the package README)',
        '# IPs every new API key is restricted to, comma separated',
        'PLESK_ALLOWED_IPS=',
        '# Server names, comma separated, each with its own PLESK_<NAME>_* keys like the example below',
        'PLESK_SERVERS=',
        '# PLESK_STAGING2_URL=',
        '# PLESK_STAGING2_API_KEY=',
        '# PLESK_STAGING2_SSH_HOST=',
        '# PLESK_STAGING2_STAGING_PARENT=',
        '# Optional: document root inside the site folder, and the Deployer inventory file (defaults shown)',
        '# PLESK_DOCUMENT_ROOT=current/public',
        '# PLESK_HOST_INVENTORY=host_inventory.yaml',
    ];

    /**
     * @return string[]
     */
    protected function list(string $key): array
    {
        return array_values(array_filter(array_map('trim', explode(',', static::get($key))), 'strlen'));
    }
    /**
     * @return string[]
     */
    public function servers(): array
    {
        return $this->list('PLESK_SERVERS');
    }

    /**
     * IPs every new API key is restricted to.
     *
     * @return string[]
     *
     * @throws InvalidArgumentException when an entry is not an IP address
     */
    public function allowedIps(): array
    {
        $ips = $this->list('PLESK_ALLOWED_IPS');

        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
                throw new InvalidArgumentException(sprintf('PLESK_ALLOWED_IPS contains an invalid IP address: %s', $ip));
            }
        }

        return $ips;
    }

    public function url(string $server): string
    {
        return rtrim(static::get($this->key($server, 'URL')), '/');
    }

    public function apiKey(string $server): string
    {
        return static::get($this->key($server, 'API_KEY'));
    }

    public function sshHost(string $server): string
    {
        return static::get($this->key($server, 'SSH_HOST'));
    }

    public function stagingParent(string $server): string
    {
        return static::get($this->key($server, 'STAGING_PARENT'));
    }

    /**
     * The .env variable name for one of a server's settings, e.g. PLESK_STAGING2_URL.
     */
    public function key(string $server, string $setting): string
    {
        return 'PLESK_' . strtoupper(preg_replace('/[^A-Za-z0-9]/', '_', $server)) . '_' . $setting;
    }

    /**
     * The document root, relative to the site folder (which is also Deployer's deploy_path).
     */
    public function documentRoot(): string
    {
        return trim(static::get('PLESK_DOCUMENT_ROOT', 'current/public'), '/');
    }

    /**
     * The Deployer inventory file, relative to the project root.
     */
    public function hostInventory(): string
    {
        return static::get('PLESK_HOST_INVENTORY', 'host_inventory.yaml');
    }
}
