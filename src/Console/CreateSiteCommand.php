<?php

namespace PleskServerKit\Console;

use Throwable;
use RuntimeException;
use PleskServerKit\Ssh\SshConfig;
use Concrete\Core\Console\Command;
use PleskServerKit\Support\DbUser;
use PleskServerKit\Api\PleskClient;
use PleskServerKit\Project\EnvFile;
use PleskServerKit\Support\Password;
use PleskServerKit\Config\ServerConfig;
use PleskServerKit\Project\HostInventory;
use Symfony\Component\Console\Question\ChoiceQuestion;

/**
 * Creates a site's staging or production instance on a Plesk server:
 * domain/subdomain, SSH shell, PHP version, database and user, then updates the
 * project's env file, ~/.ssh/config and host_inventory.yaml.
 */
class CreateSiteCommand extends Command
{
    private const DOMAIN = '/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/';

    /**
     * @var string[] what has been created so far, reported if a later step fails
     */
    private array $created = [];
    protected $signature = 'plesk:create-site {environment : staging or production}';

    protected $description = 'Create a staging or production instance of this site on a Plesk server.';

    private function createSite(string $environment): void
    {
        $config = new ServerConfig();
        $servers = $config->servers();
        if ($servers === []) {
            throw new RuntimeException('Set PLESK_SERVERS in .env.');
        }

        $server = count($servers) === 1 ? $servers[0] : $this->choose('Plesk server', $servers, $servers[0]);
        $plesk = PleskClient::forServer($config, $server);
        $plesk->server(); // fails early on a bad URL or key

        $root = dirname(DIR_BASE);
        $siteLabel = trim(preg_replace('/[^a-z0-9-]+/', '-', strtolower(explode('.', basename($root))[0])), '-');
        $isSubdomain = $environment === 'staging'
            || $this->choose('Create a', ['domain', 'subdomain'], 'domain') === 'subdomain';

        $ftpLogin = null;
        $ftpPassword = null;
        $parent = null;

        if ($isSubdomain) {
            $parent = $this->askDomain('Parent domain', $environment === 'staging' ? ($config->stagingParent($server) ?: null) : null);
            $prefix = strtolower($this->askRequired('Subdomain prefix', $siteLabel));
            $name = $prefix . '.' . $parent;
            if (preg_match(self::DOMAIN, $name) !== 1) {
                throw new RuntimeException(sprintf('"%s" is not a valid domain name.', $name));
            }

            $request = ['parent_domain' => ['name' => $parent]];
        } else {
            $name = $this->askDomain('Domain name', basename($root));

            $owners = ['admin'];
            foreach ($plesk->clients() as $client) {
                if ($client['type'] !== 'admin') {
                    $owners[] = $client['login'];
                }
            }
            $owner = $this->choose('Owner', $owners, 'admin');
            $plan = trim((string) $this->output->ask('Service plan name (blank for none)', ''));

            $ftpLogin = $this->askRequired('FTP/system user login', substr($name, 0, 20) . '_' . bin2hex(random_bytes(3)));
            $ftpPassword = Password::generate();

            $request = ['hosting_settings' => ['ftp_login' => $ftpLogin, 'ftp_password' => $ftpPassword]];
            if ($owner !== 'admin') {
                $request['owner_client'] = ['login' => $owner];
            }
            if ($plan !== '') {
                $request['plan'] = ['name' => $plan];
            }
        }

        $request['name'] = $name;
        $request['hosting_type'] = 'virtual';
        $request['hosting_settings']['www_root'] = $name . '/current/public';

        $existing = $plesk->findDomain($name);
        if ($existing !== null) {
            // e.g. a re-run after an earlier failure, since nothing is rolled back
            if (!$this->output->confirm("{$name} already exists in Plesk. Continue setting it up?", false)) {
                throw new RuntimeException("{$name} already exists.");
            }
            $domainId = (int) $existing['id'];
        } else {
            $this->output->section('Creating ' . $name);
            $domainId = (int) $plesk->createDomain($request)['id'];
            $this->created[] = ($isSubdomain ? 'Subdomain ' : 'Subscription ') . $name;
        }

        if (!$isSubdomain) {
            $plesk->cli('subscription', ['--update', $name, '-shell', '/bin/sh']);
            $this->output->writeln('SSH access set to /bin/sh');
        }

        $this->setPhp($plesk, $domainId);
        [$dbName, $dbUser, $dbPassword, $dbHost] = $this->createDatabase($plesk, $domainId, $name, $siteLabel, $environment);

        $envFile = $root . '/' . ($environment === 'staging' ? '.env.staging' : '.env.dist');
        $envValues = ['DB_USERNAME' => $dbUser, 'DB_PASSWORD' => $dbPassword, 'DB_DATABASE' => $dbName, 'DB_HOSTNAME' => $dbHost];
        if ($ftpLogin !== null) {
            $envValues += ['FTP_USERNAME' => $ftpLogin, 'FTP_PASSWORD' => $ftpPassword];
        }
        EnvFile::set($envFile, $envValues);
        $this->output->writeln('Updated ' . basename($envFile));

        $alias = $this->setUpSsh($plesk, $config, $server, $environment, $domainId, $isSubdomain ? (string) $parent : $name, $ftpLogin);

        HostInventory::set($root . '/host_inventory.yaml', $environment, ['hostname' => $alias, 'deploy_path' => '~/' . $name]);
        $this->output->writeln('Updated host_inventory.yaml');

        $rows = [['Domain', $name], ['Document root', $name . '/current/public'], ['SSH host', $alias], ['Database', $dbName], ['DB user', $dbUser], ['DB password', $dbPassword], ['DB host', $dbHost]];
        if ($ftpLogin !== null) {
            $rows[] = ['FTP/system user', $ftpLogin];
            $rows[] = ['FTP password', (string) $ftpPassword];
        }
        $this->output->success('Site created.');
        $this->output->table(['', ''], $rows);
    }

    private function setPhp(PleskClient $plesk, int $domainId): void
    {
        $choices = [];
        $default = null;
        $defaultVersion = '0';

        foreach ($plesk->phpHandlers($domainId) as $handler) {
            $label = sprintf('%s (%s)', $handler['full_version'] ?? $handler['version'], $handler['type']);
            $choices[$handler['id']] = $label;
            if ($handler['type'] === 'fpm' && version_compare($handler['full_version'] ?? $handler['version'], $defaultVersion, '>')) {
                $default = $handler['id'];
                $defaultVersion = $handler['full_version'] ?? $handler['version'];
            }
        }

        if ($choices === []) {
            throw new RuntimeException('Plesk lists no PHP handlers for this domain.');
        }

        $handlerId = $this->choose('PHP version', $choices, $default ?? array_key_first($choices));
        $plesk->setPhp($domainId, $handlerId);
        $this->output->writeln('PHP set to ' . $choices[$handlerId]);
    }

    /**
     * @return array{string, string, string, string} name, user, password, host
     */
    private function createDatabase(PleskClient $plesk, int $domainId, string $domainName, string $siteLabel, string $environment): array
    {
        $servers = array_values(array_filter($plesk->dbServers(), fn(array $s) => $s['type'] === 'mysql'));
        if ($servers === []) {
            throw new RuntimeException('Plesk lists no MySQL database server.');
        }
        $dbServer = current(array_filter($servers, fn(array $s) => !empty($s['is_default']))) ?: $servers[0];

        $base = preg_replace('/[^a-z0-9_]/', '_', strtolower($siteLabel));
        $dbName = $this->askRequired('Database name', $base . '_' . ($environment === 'staging' ? 'staging' : 'live'));
        $dbPassword = Password::generate();
        $existing = current(array_filter($plesk->databases(), fn(array $db) => $db['name'] === $dbName)) ?: null;

        if ($existing === null) {
            $databaseId = (int) $plesk->createDatabase($dbName, $domainId, (int) $dbServer['id'])['id'];
            $this->created[] = 'Database ' . $dbName;
        } else {
            // e.g. a re-run after an earlier failure, since nothing is rolled back
            $owner = $existing['parent_domain']['name'] ?? ('domain ID ' . ($existing['parent_domain']['id'] ?? '?'));
            if (!$this->output->confirm("Database {$dbName} already exists (belongs to {$owner}). Reuse it?", false)) {
                throw new RuntimeException("Database {$dbName} already exists. Choose another name.");
            }
            $databaseId = (int) $existing['id'];
        }

        // The REST API files the database under the subscription only; this sets its related site.
        try {
            $plesk->cli('database', ['--assign-to-domain', $dbName, '-domain', $domainName, '-type', 'mysql']);
        } catch (RuntimeException $e) {
            if ($existing === null) {
                throw $e;
            }
            $this->output->warning("Could not link {$dbName} to {$domainName} (it may already be linked): " . $e->getMessage());
        }

        $users = $existing === null ? [] : $plesk->dbUsers($databaseId);
        if ($users !== []) {
            // The earlier run's password was never saved, so set a new one.
            $dbUser = (string) $users[0]['login'];
            $plesk->updateDbUser((int) $users[0]['id'], $dbUser, $dbPassword);
            $this->output->writeln("Database {$dbName} reused; user {$dbUser} given a new password");
        } else {
            $dbUser = DbUser::forDomain($domainName);
            $plesk->createDbUser($dbUser, $dbPassword, $databaseId);
            $this->created[] = 'Database user ' . $dbUser;
            $this->output->writeln("Database {$dbName} and user {$dbUser} ready");
        }

        return [$dbName, $dbUser, $dbPassword, (string) $dbServer['host']];
    }

    /**
     * Returns the ~/.ssh/config alias, creating the key and Host entry if it doesn't exist yet.
     */
    private function setUpSsh(PleskClient $plesk, ServerConfig $config, string $server, string $environment, int $domainId, string $subscription, ?string $systemUser): string
    {
        $default = $environment === 'staging' ? ($config->sshHost($server) ?: null) : $subscription;
        $alias = $this->askRequired('SSH host alias', $default);
        $ssh = SshConfig::forCurrentUser();

        if ($ssh->hasHost($alias)) {
            $this->output->writeln("Using existing SSH host {$alias}");

            return $alias;
        }

        $systemUser ??= $this->askRequired("System user of {$subscription}", null);
        $hostname = (string) parse_url($config->url($server), PHP_URL_HOST);
        $publicKey = $ssh->generateKey($alias);

        $plesk->exec($domainId, ['sh', '-c', 'mkdir -p ~/.ssh && chmod 700 ~/.ssh && cat >> ~/.ssh/authorized_keys && chmod 600 ~/.ssh/authorized_keys'], $publicKey . "\n");
        $ssh->addHost($alias, $hostname, $systemUser);
        $this->output->writeln("SSH key {$ssh->keyPath($alias)} installed and Host {$alias} added to ~/.ssh/config");

        return $alias;
    }

    private function askRequired(string $question, ?string $default): string
    {
        return $this->output->ask($question, $default, function (?string $value) {
            if (trim((string) $value) === '') {
                throw new RuntimeException('A value is required.');
            }

            return trim($value);
        });
    }

    private function askDomain(string $question, ?string $default): string
    {
        return strtolower($this->output->ask($question, $default, function (?string $value) {
            $value = strtolower(trim((string) $value));
            if (preg_match(self::DOMAIN, $value) !== 1) {
                throw new RuntimeException('Enter a valid domain name, e.g. example.co.uk.');
            }

            return $value;
        }));
    }

    /**
     * Concrete's OutputStyle::choice() passes null to setMultiselect(), which newer Symfony rejects.
     */
    private function choose(string $question, array $choices, string $default): string
    {
        return (string) $this->output->askQuestion(new ChoiceQuestion($question, $choices, $default));
    }

    public function handle(): int
    {
        $environment = (string) $this->argument('environment');
        if (!in_array($environment, ['staging', 'production'], true)) {
            $this->output->error('The environment must be "staging" or "production".');

            return static::FAILURE;
        }

        try {
            $this->createSite($environment);
        } catch (Throwable $e) {
            $this->output->error($e->getMessage());
            if ($this->created !== []) {
                $this->output->warning("Already created (not rolled back):\n- " . implode("\n- ", $this->created));
            }

            return static::FAILURE;
        }

        return static::SUCCESS;
    }
}
