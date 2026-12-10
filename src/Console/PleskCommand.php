<?php

namespace PleskServerKit\Console;

use RuntimeException;
use PleskServerKit\Ssh\SshConfig;
use Concrete\Core\Console\Command;
use PleskServerKit\Api\PleskClient;
use PleskServerKit\Config\ServerConfig;
use PleskServerKit\Project\HostInventory;
use Symfony\Component\Console\Question\ChoiceQuestion;

/**
 * Shared by the plesk:* commands. Tests replace plesk() and ssh().
 */
abstract class PleskCommand extends Command
{
    protected function plesk(ServerConfig $config, string $server): PleskClient
    {
        return PleskClient::forServer($config, $server);
    }

    protected function ssh(): SshConfig
    {
        return SshConfig::forCurrentUser();
    }

    protected function projectRoot(): string
    {
        return dirname(DIR_BASE);
    }

    /**
     * Where an environment's credentials are written: .env.staging or .env.production, never the tracked .env.dist.
     */
    protected function envFile(string $environment): string
    {
        return $this->projectRoot() . '/.env.' . $environment;
    }

    protected function environment(): string
    {
        $environment = (string) $this->argument('environment');
        if (!in_array($environment, ['staging', 'production'], true)) {
            throw new RuntimeException('The environment must be "staging" or "production".');
        }

        return $environment;
    }

    /**
     * The option's value when given (validated as an answer), otherwise asks.
     * Uses ChoiceQuestion directly: Concrete's OutputStyle::choice() passes null to setMultiselect(), which newer Symfony rejects.
     */
    protected function choose(string $question, array $choices, string $default, ?string $option = null): string
    {
        $choice = new ChoiceQuestion($question, $choices, $default);
        $value = $option === null ? null : $this->input->getOption($option);

        return (string) ($value !== null ? ($choice->getValidator())($value) : $this->output->askQuestion($choice));
    }

    /**
     * The environment's domain (from the inventory's deploy_path) and the server it is on.
     * Asks which server (or takes --server) when it is on more than one.
     *
     * @return array{string, PleskClient, string, array} server, client, domain, Plesk's domain record
     */
    protected function findInstance(string $environment): array
    {
        $config = new ServerConfig();
        $domain = basename((string) HostInventory::get($this->projectRoot() . '/' . $config->hostInventory(), $environment, 'deploy_path'));
        if ($domain === '' || $domain === '~') {
            throw new RuntimeException("The {$environment} deploy_path is not set, so there is no domain.");
        }

        $found = [];
        foreach ($config->servers() as $server) {
            $plesk = $this->plesk($config, $server);
            if (($existing = $plesk->findDomain($domain)) !== null) {
                $found[$server] = [$plesk, $existing];
            }
        }
        if ($found === []) {
            throw new RuntimeException("{$domain} is not on any server in PLESK_SERVERS.");
        }
        $server = count($found) === 1 ? (string) array_key_first($found) : $this->choose('Plesk server', array_keys($found), (string) array_key_first($found), 'server');
        [$plesk, $existing] = $found[$server] ?? throw new RuntimeException("{$domain} is not on {$server}.");

        return [$server, $plesk, $domain, $existing];
    }
}
