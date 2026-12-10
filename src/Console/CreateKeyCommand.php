<?php

namespace PleskServerKit\Console;

use Throwable;
use RuntimeException;
use Concrete\Core\Console\Command;
use PleskServerKit\Api\PleskClient;
use PleskServerKit\Config\ServerConfig;
use Symfony\Component\Console\Question\ChoiceQuestion;

/**
 * Generates a Plesk API key restricted to PLESK_ALLOWED_IPS, using the admin login once.
 * Nothing is stored: the key is printed for pasting into .env.
 */
class CreateKeyCommand extends Command
{
    protected $signature = 'plesk:create-key {server? : A server name from PLESK_SERVERS}';

    protected $description = 'Create a Plesk API key restricted to PLESK_ALLOWED_IPS.';

    /**
     * Concrete's OutputStyle::choice() passes null to setMultiselect(), which newer Symfony rejects.
     */
    private function choose(string $question, array $choices, string $default): string
    {
        return (string) $this->output->askQuestion(new ChoiceQuestion($question, $choices, $default));
    }

    public function handle(): int
    {
        try {
            $config = new ServerConfig();
            $ips = $config->allowedIps();
            if ($ips === []) {
                throw new RuntimeException('Set PLESK_ALLOWED_IPS in .env first, so the key is never unrestricted.');
            }

            $server = (string) ($this->argument('server') ?: '');
            $servers = $config->servers();
            if ($server === '') {
                $server = $servers === []
                    ? $this->ask('Server name (e.g. staging2)')
                    : $this->choose('Plesk server', $servers, $servers[0]);
            }
            $server = trim((string) $server);
            if ($server === '') {
                throw new RuntimeException('A server name is required.');
            }

            $url = $config->url($server) ?: $this->output->ask('Plesk URL', null, function (?string $value) {
                if (preg_match('#^https://[^/\s]+#', (string) $value) !== 1) {
                    throw new RuntimeException('Enter the panel URL, e.g. https://server.example.com:8443');
                }

                return rtrim(trim($value), '/');
            });

            $login = (string) $this->output->ask('Plesk admin login', 'admin');
            $password = (string) $this->output->askHidden('Plesk admin password');

            $client = new PleskClient($url, ['Authorization' => 'Basic ' . base64_encode($login . ':' . $password)]);
            $key = $client->createApiKey($ips, 'LGT local tooling (' . gethostname() . ')')['key'];
        } catch (Throwable $e) {
            $this->output->error($e->getMessage());

            return static::FAILURE;
        }

        $this->output->success('API key created, restricted to ' . implode(', ', $ips) . '. Add these lines to .env:');
        if (!in_array($server, $servers, true)) {
            $this->output->writeln('PLESK_SERVERS=' . implode(',', [...$servers, $server]));
        }
        if ($config->url($server) === '') {
            $this->output->writeln($config->key($server, 'URL') . '=' . $url);
        }
        $this->output->writeln($config->key($server, 'API_KEY') . '=' . $key);

        return static::SUCCESS;
    }
}
