<?php

namespace PleskServerKit\Console;

use Throwable;
use RuntimeException;
use PleskServerKit\Api\PleskClient;
use Symfony\Component\Process\Process;
use PleskServerKit\Config\ServerConfig;
use PleskServerKit\Support\{DbUser, Password};
use PleskServerKit\Project\{EnvFile, HostInventory};

/**
 * Creates a site's staging or production instance on a Plesk server:
 * domain/subdomain, SSH shell, PHP version, database and user, then updates the
 * environment's env file, ~/.ssh/config and the Deployer inventory.
 *
 * Every question has an option, so with -n (--no-interaction) it runs unattended.
 * If a step fails, what this run created in Plesk is removed (after asking).
 */
class CreateSiteCommand extends PleskCommand
{
    private const DOMAIN = '/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/';

    /**
     * @var array<int, array{string, callable}> what this run created in Plesk, and how to remove it
     */
    private array $created = [];

    protected $signature = 'plesk:create-site
        {environment : staging or production}
        {--server= : A server name from PLESK_SERVERS}
        {--type= : domain or subdomain (production only; staging is always a subdomain)}
        {--parent= : Parent domain of the subdomain}
        {--prefix= : Subdomain prefix}
        {--domain= : Domain name of the new subscription}
        {--owner= : Login of the subscription owner (admin by default)}
        {--plan= : Service plan name (none by default)}
        {--ftp-login= : FTP/system user login of the new subscription}
        {--php= : PHP version, e.g. 8.3 (the newest FPM handler of it is used)}
        {--db-name= : Database name}
        {--ssh-alias= : ~/.ssh/config Host alias}
        {--system-user= : System user of the parent subscription, when a new SSH Host is added}
        {--reuse : Carry on with a domain or database that already exists}
        {--dry-run : Ask everything and show the plan without changing anything}';

    protected $description = 'Create a staging or production instance of this site on a Plesk server.';

    private function createSite(string $environment): void
    {
        $config = new ServerConfig();
        $servers = $config->servers();
        if ($servers === []) {
            throw new RuntimeException('Set PLESK_SERVERS in .env.');
        }

        $server = count($servers) === 1 && $this->input->getOption('server') === null ? $servers[0] : $this->choose('Plesk server', $servers, $servers[0], 'server');
        $plesk = $this->plesk($config, $server);
        $plesk->server(); // fails early on a bad URL or key

        $root = $this->projectRoot();
        $inventory = $root . '/' . $config->hostInventory();
        HostInventory::get($inventory, $environment, 'hostname'); // fails early when the file or block is missing
        $envFile = $this->envFile($environment);
        $this->assertIgnored($root, $envFile);

        $siteLabel = trim(preg_replace('/[^a-z0-9-]+/', '-', strtolower(explode('.', basename($root))[0])), '-');
        $isSubdomain = $environment === 'staging'
            || $this->choose('Create a', ['domain', 'subdomain'], 'domain', 'type') === 'subdomain';

        $ftpLogin = null;
        $ftpPassword = null;
        $owner = 'admin';
        $plan = '';

        if ($isSubdomain) {
            $parent = $this->askDomain('Parent domain', $environment === 'staging' ? ($config->stagingParent($server) ?: null) : null, 'parent');
            $name = strtolower($this->askRequired('Subdomain prefix', $siteLabel, 'prefix')) . '.' . $parent;
            if (preg_match(self::DOMAIN, $name) !== 1) {
                throw new RuntimeException(sprintf('"%s" is not a valid domain name.', $name));
            }
            $subscription = $parent;

            $request = ['parent_domain' => ['name' => $parent]];
        } else {
            $name = $this->askDomain('Domain name', basename($root), 'domain');
            $subscription = $name;

            $owners = ['admin'];
            foreach ($plesk->clients() as $client) {
                if ($client['type'] !== 'admin') {
                    $owners[] = $client['login'];
                }
            }
            $owner = $this->choose('Owner', $owners, 'admin', 'owner');
            $plan = $this->answer('Service plan name (blank for none)', '', 'plan', fn(?string $value) => trim((string) $value));

            $ftpLogin = $this->askRequired('FTP/system user login', substr($name, 0, 20) . '_' . bin2hex(random_bytes(3)), 'ftp-login');
            $ftpPassword = Password::generate();

            $request = ['hosting_settings' => ['ftp_login' => $ftpLogin, 'ftp_password' => $ftpPassword]];
            if ($owner !== 'admin') {
                $request['owner_client'] = ['login' => $owner];
            }
            if ($plan !== '') {
                $request['plan'] = ['name' => $plan];
            }
        }

        $docRoot = $name . '/' . $config->documentRoot();
        $request['name'] = $name;
        $request['hosting_type'] = 'virtual';
        $request['hosting_settings']['www_root'] = $docRoot;

        $existing = $plesk->findDomain($name);
        if ($existing !== null) {
            // e.g. a re-run after an earlier failure that was not rolled back
            if (!$this->confirmReuse("{$name} already exists in Plesk. Continue setting it up?")) {
                throw new RuntimeException("{$name} already exists.");
            }
            // The subscription keeps the FTP user it was made with; these were never sent to Plesk.
            $ftpLogin = $ftpPassword = null;
        }

        [$dbServer, $dbName, $existingDb] = $this->planDatabase($plesk, $siteLabel, $environment);

        $default = $environment === 'staging' ? ($config->sshHost($server) ?: null) : $subscription;
        $alias = $this->askRequired('SSH host alias', $default, 'ssh-alias');
        $ssh = $this->ssh();
        $newHost = !$ssh->hasHost($alias);
        if ($newHost) {
            $systemUser = $ftpLogin ?? $this->askRequired("System user of {$subscription}", null, 'system-user');
            $hostname = (string) parse_url($config->url($server), PHP_URL_HOST);
            $ip = gethostbyname($hostname); // returns the name unchanged when it can't be resolved
        }

        if ($this->input->getOption('dry-run')) {
            $this->output->title('Dry run: nothing has been changed');
            $this->output->table(['', ''], [
                ['Server', $server],
                [$existing === null ? 'Create' : 'Reuse', ($isSubdomain ? 'subdomain ' : 'subscription ') . $name],
                ...($isSubdomain ? [] : [['Owner / plan', $owner . ' / ' . ($plan ?: 'none')], ['FTP/system user', $ftpLogin ?? 'existing'], ['SSH access', '/bin/sh']]),
                ['Document root', $docRoot],
                ['PHP', $this->input->getOption('php') ?: 'asked once the domain exists'],
                [$existingDb === null ? 'Create database' : 'Reuse database', $dbName . ' on ' . $dbServer['host']],
                ['SSH host', $newHost ? "new: {$alias} ({$systemUser}@{$ip}), key {$ssh->keyPath($alias)}" : "existing: {$alias}"],
                ['Write', basename($envFile) . ', ' . basename($inventory)],
            ]);

            return;
        }

        if ($existing === null) {
            $this->output->section('Creating ' . $name);
            $domainId = (int) $plesk->createDomain($request)['id'];
            $this->created(($isSubdomain ? 'Subdomain ' : 'Subscription ') . $name, fn() => $plesk->deleteDomain($domainId));
        } else {
            $domainId = (int) $existing['id'];
        }

        if (!$isSubdomain) {
            $plesk->cli('subscription', ['--update', $name, '-shell', '/bin/sh']);
            $this->output->writeln('SSH access set to /bin/sh');
        }

        $this->setPhp($plesk, $domainId);
        [$dbUser, $dbPassword] = $this->createDatabase($plesk, $domainId, $name, $dbName, (int) $dbServer['id'], $existingDb);

        if ($newHost) {
            $publicKey = $ssh->generateKey($alias);
            // Appends the key only if it isn't there already, so re-runs don't duplicate it.
            $plesk->exec($domainId, ['sh', '-c', 'mkdir -p ~/.ssh && chmod 700 ~/.ssh && touch ~/.ssh/authorized_keys && chmod 600 ~/.ssh/authorized_keys && k=$(cat) && (grep -qxF "$k" ~/.ssh/authorized_keys || printf "%s\n" "$k" >> ~/.ssh/authorized_keys)'], $publicKey . "\n");
        }

        $envValues = ['DB_USERNAME' => $dbUser, 'DB_PASSWORD' => $dbPassword, 'DB_DATABASE' => $dbName, 'DB_HOSTNAME' => (string) $dbServer['host']];
        if ($ftpLogin !== null) {
            $envValues += ['FTP_USERNAME' => $ftpLogin, 'FTP_PASSWORD' => (string) $ftpPassword];
        }
        EnvFile::set($envFile, $envValues);
        $this->output->writeln('Updated ' . basename($envFile));

        if ($newHost) {
            $ssh->addHost($alias, $ip, $systemUser);
            $this->output->writeln("SSH key {$ssh->keyPath($alias)} installed and Host {$alias} added to ~/.ssh/config");
        } else {
            $this->output->writeln("Using existing SSH host {$alias}");
        }

        HostInventory::set($inventory, $environment, ['hostname' => $alias, 'deploy_path' => '~/' . $name]);
        $this->output->writeln('Updated ' . basename($inventory));

        $this->output->success('Site created. Passwords are in ' . basename($envFile) . '.');
        $this->output->table(['', ''], [['Domain', $name], ['Document root', $docRoot], ['SSH host', $alias], ['Database', $dbName], ['DB user', $dbUser], ...($ftpLogin === null ? [] : [['FTP/system user', $ftpLogin]])]);
    }

    /**
     * Refuses to write credentials to a file git would commit.
     */
    private function assertIgnored(string $root, string $file): void
    {
        // Exit code 1 means not ignored; 128 means not a git repository.
        if ((new Process(['git', 'check-ignore', '-q', basename($file)], $root))->run() === 1) {
            throw new RuntimeException(sprintf('Git does not ignore %s. Add it to .gitignore first, as it will hold passwords.', basename($file)));
        }
    }

    private function setPhp(PleskClient $plesk, int $domainId): void
    {
        $wanted = (string) $this->input->getOption('php');
        $choices = [];
        $default = null;
        $defaultVersion = '0';

        foreach ($plesk->phpHandlers($domainId) as $handler) {
            $version = $handler['full_version'] ?? $handler['version'];
            if ($wanted !== '' && !str_starts_with($version . '.', $wanted . '.')) {
                continue;
            }
            $choices[$handler['id']] = sprintf('%s (%s)', $version, $handler['type']);
            if ($handler['type'] === 'fpm' && version_compare($version, $defaultVersion, '>')) {
                $default = $handler['id'];
                $defaultVersion = $version;
            }
        }

        if ($choices === []) {
            throw new RuntimeException($wanted === '' ? 'Plesk lists no PHP handlers for this domain.' : "Plesk has no PHP {$wanted} handler for this domain.");
        }

        $default ??= array_key_first($choices);
        $handlerId = $wanted !== '' ? $default : $this->choose('PHP version', $choices, $default);
        $plesk->setPhp($domainId, $handlerId);
        $this->output->writeln('PHP set to ' . $choices[$handlerId]);
    }

    /**
     * Asks for the database name and checks Plesk for it, changing nothing.
     *
     * @return array{array, string, ?array} the MySQL server, the name, and the database if it already exists
     */
    private function planDatabase(PleskClient $plesk, string $siteLabel, string $environment): array
    {
        $servers = array_values(array_filter($plesk->dbServers(), fn(array $s) => $s['type'] === 'mysql'));
        if ($servers === []) {
            throw new RuntimeException('Plesk lists no MySQL database server.');
        }
        $dbServer = current(array_filter($servers, fn(array $s) => !empty($s['is_default']))) ?: $servers[0];

        $base = preg_replace('/[^a-z0-9_]/', '_', strtolower($siteLabel));
        $dbName = $this->askRequired('Database name', $base . '_' . ($environment === 'staging' ? 'staging' : 'live'), 'db-name');
        $existing = current(array_filter($plesk->databases(), fn(array $db) => $db['name'] === $dbName)) ?: null;

        if ($existing !== null) {
            // e.g. a re-run after an earlier failure that was not rolled back
            $owner = $existing['parent_domain']['name'] ?? ('domain ID ' . ($existing['parent_domain']['id'] ?? '?'));
            if (!$this->confirmReuse("Database {$dbName} already exists (belongs to {$owner}). Reuse it?")) {
                throw new RuntimeException("Database {$dbName} already exists. Choose another name.");
            }
        }

        return [$dbServer, $dbName, $existing];
    }

    /**
     * @return array{string, string} user, password
     */
    private function createDatabase(PleskClient $plesk, int $domainId, string $domainName, string $dbName, int $serverId, ?array $existing): array
    {
        $dbPassword = Password::generate();

        if ($existing === null) {
            $databaseId = (int) $plesk->createDatabase($dbName, $domainId, $serverId)['id'];
            $this->created('Database ' . $dbName, fn() => $plesk->deleteDatabase($databaseId));
        } else {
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
            $userId = (int) $plesk->createDbUser($dbUser, $dbPassword, $databaseId)['id'];
            $this->created('Database user ' . $dbUser, fn() => $plesk->deleteDbUser($userId));
            $this->output->writeln("Database {$dbName} and user {$dbUser} ready");
        }

        return [$dbUser, $dbPassword];
    }

    private function created(string $label, callable $remove): void
    {
        $this->created[] = [$label, $remove];
    }

    /**
     * Removes what this run created, newest first, after asking (yes with -n).
     */
    private function rollBack(): void
    {
        if ($this->created === []) {
            return;
        }

        $list = "\n- " . implode("\n- ", array_column($this->created, 0));
        if (!$this->output->confirm('Remove what this run created in Plesk?' . $list, true)) {
            $this->output->warning('Left in place, remove it in Plesk:' . $list);

            return;
        }

        foreach (array_reverse($this->created) as [$label, $remove]) {
            try {
                $remove();
                $this->output->writeln('Removed ' . $label);
            } catch (Throwable $e) {
                $this->output->warning("Could not remove {$label}, remove it in Plesk: " . $e->getMessage());
            }
        }
    }

    private function confirmReuse(string $question): bool
    {
        return $this->input->getOption('reuse') || $this->output->confirm($question, false);
    }

    /**
     * The option's value when given, otherwise asks; validated either way.
     */
    private function answer(string $question, ?string $default, string $option, callable $validator): string
    {
        $value = $this->input->getOption($option);
        $value = $value !== null ? $validator($value) : $this->output->ask($question, $default, $validator);

        // With -n and no default, Symfony returns null without validating.
        return $value ?? throw new RuntimeException("{$question}: pass --{$option}.");
    }

    private function askRequired(string $question, ?string $default, string $option): string
    {
        return $this->answer($question, $default, $option, function (?string $value) {
            if (trim((string) $value) === '') {
                throw new RuntimeException('A value is required.');
            }

            return trim($value);
        });
    }

    private function askDomain(string $question, ?string $default, string $option): string
    {
        return $this->answer($question, $default, $option, function (?string $value) {
            $value = strtolower(trim((string) $value));
            if (preg_match(self::DOMAIN, $value) !== 1) {
                throw new RuntimeException('Enter a valid domain name, e.g. example.co.uk.');
            }

            return $value;
        });
    }

    public function handle(): int
    {
        try {
            $this->createSite($this->environment());
        } catch (Throwable $e) {
            $this->output->error($e->getMessage());
            $this->rollBack();

            return static::FAILURE;
        }

        return static::SUCCESS;
    }
}
