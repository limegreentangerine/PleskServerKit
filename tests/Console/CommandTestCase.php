<?php

namespace PleskServerKit\Tests\Console;

use Throwable;
use RuntimeException;
use PHPUnit\Framework\TestCase;
use PleskServerKit\Ssh\SshConfig;
use PleskServerKit\Api\PleskClient;
use PleskServerKit\Config\ServerConfig;
use PleskServerKit\Console\{CreateSiteCommand, DestroyCommand, StatusCommand};
use Symfony\Component\Console\{Input\InputInterface, Output\OutputInterface, Tester\CommandTester};

if (!defined('DIR_BASE')) {
    define('DIR_BASE', sys_get_temp_dir() . '/plesk-server-kit-test/public');
}

/**
 * Runs the commands against a fake Plesk, in a temporary project whose .env, inventory and ~/.ssh are real files.
 */
abstract class CommandTestCase extends TestCase
{
    protected string $root;

    protected string $sshDir;

    /**
     * @param array<string, array|Throwable> $routes "METHOD path" => response
     */
    protected function plesk(array $routes): FakePlesk
    {
        return new FakePlesk($routes);
    }

    protected function runCommand(string $command, FakePlesk $plesk, array $input, array $answers = []): CommandTester
    {
        $command = new (['destroy' => TestDestroy::class, 'status' => TestStatus::class][$command] ?? TestCreateSite::class)($plesk, $this->sshDir);
        $tester = new CommandTester($command);
        $tester->setInputs($answers);
        $tester->execute($input, ['interactive' => $answers !== []]);

        return $tester;
    }

    protected function setUp(): void
    {
        $this->root = dirname(DIR_BASE);
        $this->sshDir = $this->root . '/ssh';
        mkdir($this->sshDir, 0700, true);
        file_put_contents($this->sshDir . '/config', "Host existing\n  Hostname 1.2.3.4\n");
        file_put_contents($this->root . '/.env', "PLESK_SERVERS=s1\nPLESK_S1_URL=https://127.0.0.1:8443\nPLESK_S1_API_KEY=k\nPLESK_S1_STAGING_PARENT=staging.example.com\n");
        file_put_contents($this->root . '/host_inventory.yaml', "hosts:\n    staging:\n        hostname: old\n        deploy_path:\n\n    production:\n        hostname:\n        deploy_path:\n");
        \Closure::bind(fn() => static::$fileValues = null, null, ServerConfig::class)();
    }

    protected function tearDown(): void
    {
        (new \Symfony\Component\Process\Process(['rm', '-rf', $this->root]))->mustRun();
    }
}

class FakePlesk extends PleskClient
{
    /**
     * @var string[] "METHOD path" of every request, in order
     */
    public array $calls = [];

    /**
     * @var array<string, ?array> the data last sent with each "METHOD path"
     */
    public array $sent = [];

    public function __construct(private array $routes)
    {
        parent::__construct('https://127.0.0.1:8443', []);
    }

    public function request(string $method, string $path, ?array $data = null, bool $notFoundIsEmpty = false): array
    {
        $this->calls[] = "{$method} {$path}";
        $this->sent["{$method} {$path}"] = $data;
        $response = $this->routes["{$method} {$path}"] ?? throw new RuntimeException("Unexpected {$method} {$path}");
        if ($response instanceof Throwable) {
            throw $response;
        }

        return $response;
    }
}

trait FakeServices
{
    public function __construct(private FakePlesk $fake, private string $sshDir)
    {
        parent::__construct();
    }

    protected function plesk(ServerConfig $config, string $server): PleskClient
    {
        return $this->fake;
    }

    protected function ssh(): SshConfig
    {
        return new SshConfig($this->sshDir);
    }

    // Concrete's execute() needs its application; call handle() directly.
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        return $this->handle();
    }
}

class TestCreateSite extends CreateSiteCommand
{
    use FakeServices;
}

class TestDestroy extends DestroyCommand
{
    use FakeServices;
}

class TestStatus extends StatusCommand
{
    use FakeServices;
}
