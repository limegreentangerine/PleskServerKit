<?php

namespace PleskServerKit\Tests\Console;

use RuntimeException;
use Symfony\Component\Process\Process;

class CreateSiteCommandTest extends CommandTestCase
{
    private const NAME = 'plesk-server-kit-test.staging.example.com';

    private const STAGING = ['environment' => 'staging', '--php' => '8.3', '--ssh-alias' => 'stg', '--system-user' => 'parent_user'];

    private function stagingRoutes(array $override = []): array
    {
        return $override + [
            'GET server' => [],
            'GET domains?name=' . self::NAME => [],
            'GET dbservers' => [['id' => 1, 'type' => 'mysql', 'is_default' => true, 'host' => 'localhost']],
            'GET databases' => [],
            'POST domains' => ['id' => 7],
            'GET domains/7/php/handlers' => [
                ['id' => 'php82', 'version' => '8.2', 'full_version' => '8.2.20', 'type' => 'fpm'],
                ['id' => 'php83cgi', 'version' => '8.3', 'full_version' => '8.3.12', 'type' => 'cgi'],
                ['id' => 'php83', 'version' => '8.3', 'full_version' => '8.3.12', 'type' => 'fpm'],
            ],
            'PUT domains/7/php' => [],
            'POST databases' => ['id' => 9],
            'POST cli/database/call' => [],
            'POST dbusers' => ['id' => 11],
            'POST domains/7/exec' => [],
        ];
    }

    public function testCreatesStagingUnattended(): void
    {
        $plesk = $this->plesk($this->stagingRoutes());
        $tester = $this->runCommand('create', $plesk, self::STAGING);

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertSame(['name' => 'staging.example.com'], $plesk->sent['POST domains']['parent_domain']);
        $this->assertSame(self::NAME . '/current/public', $plesk->sent['POST domains']['hosting_settings']['www_root']);
        $this->assertSame('php83', $plesk->sent['PUT domains/7/php']['handler_id']);

        $env = file_get_contents($this->root . '/.env.staging');
        $this->assertStringContainsString("DB_DATABASE=plesk_server_kit_test_staging\n", $env);
        $this->assertStringNotContainsString('FTP_', $env);
        $this->assertStringContainsString("Host stg\n  Hostname 127.0.0.1\n  User parent_user\n  IdentityFile {$this->sshDir}/stg\n  IPQoS 0\n", file_get_contents($this->sshDir . '/config'));
        $this->assertStringContainsString("hostname: stg\n        deploy_path: ~/" . self::NAME . "\n", file_get_contents($this->root . '/host_inventory.yaml'));
        $this->assertStringNotContainsString($plesk->sent['POST dbusers']['password'], $tester->getDisplay(), 'passwords stay out of the terminal');
    }

    public function testRemovesWhatItCreatedWhenAStepFails(): void
    {
        $plesk = $this->plesk($this->stagingRoutes(['POST dbusers' => new RuntimeException('boom'), 'DELETE databases/9' => [], 'DELETE domains/7' => []]));
        $tester = $this->runCommand('create', $plesk, self::STAGING);

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertStringContainsString('boom', $tester->getDisplay());
        $this->assertSame(['DELETE databases/9', 'DELETE domains/7'], array_values(array_filter($plesk->calls, fn($c) => str_starts_with($c, 'DELETE'))));
        $this->assertFileDoesNotExist($this->root . '/.env.staging');
    }

    public function testDryRunChangesNothing(): void
    {
        $plesk = $this->plesk($this->stagingRoutes());
        $tester = $this->runCommand('create', $plesk, self::STAGING + ['--dry-run' => true]);

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertSame([], array_filter($plesk->calls, fn($c) => !str_starts_with($c, 'GET')));
        $this->assertFileDoesNotExist($this->root . '/.env.staging');
        $this->assertFileDoesNotExist($this->sshDir . '/stg');
        $this->assertStringContainsString('Dry run', $tester->getDisplay());
    }

    public function testReusingAnExistingSubscriptionWritesNoFtpLogin(): void
    {
        $plesk = $this->plesk([
            'GET server' => [],
            'GET clients' => [],
            'GET domains?name=example.com' => [['id' => 5]],
            'GET dbservers' => [['id' => 1, 'type' => 'mysql', 'host' => 'localhost']],
            'GET databases' => [],
            'POST cli/subscription/call' => [],
            'GET domains/5/php/handlers' => [['id' => 'php83', 'version' => '8.3', 'type' => 'fpm']],
            'PUT domains/5/php' => [],
            'POST databases' => ['id' => 9],
            'POST cli/database/call' => [],
            'POST dbusers' => ['id' => 11],
            'POST domains/5/exec' => [],
        ]);
        $tester = $this->runCommand('create', $plesk, ['environment' => 'production', '--type' => 'domain', '--domain' => 'example.com', '--reuse' => true, '--system-user' => 'real_user']);

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertNotContains('POST domains', $plesk->calls);
        $this->assertStringNotContainsString('FTP_', file_get_contents($this->root . '/.env.production'));
        $this->assertStringContainsString("Host example.com\n  Hostname 127.0.0.1\n  User real_user\n", file_get_contents($this->sshDir . '/config'));
    }

    public function testRefusesAnEnvFileGitWouldCommit(): void
    {
        (new Process(['git', 'init', '-q'], $this->root))->mustRun();
        $plesk = $this->plesk($this->stagingRoutes());
        $tester = $this->runCommand('create', $plesk, self::STAGING);

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertStringContainsString('Git does not ignore .env.staging', $tester->getDisplay());
        $this->assertSame(['GET server'], $plesk->calls);
    }
}
