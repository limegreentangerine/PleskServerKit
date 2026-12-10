<?php

namespace PleskServerKit\Tests\Ssh;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use PleskServerKit\Ssh\SshConfig;

class SshConfigTest extends TestCase
{
    private string $dir;

    public function testFindsHostsIncludingMultiPatternLines(): void
    {
        $ssh = new SshConfig($this->dir);

        $this->assertTrue($ssh->hasHost('staging2'));
        $this->assertTrue($ssh->hasHost('b.com'));
        $this->assertFalse($ssh->hasHost('staging'));
    }

    public function testGeneratesKeyAndAddsHost(): void
    {
        $ssh = new SshConfig($this->dir);

        $publicKey = $ssh->generateKey('example.com');
        $ssh->addHost('example.com', 'server.example.net', 'example.com_abc123');

        $this->assertStringStartsWith('ssh-ed25519 ', $publicKey);
        $this->assertSame($publicKey, $ssh->generateKey('example.com'), 'an existing key is reused');
        $this->assertTrue($ssh->hasHost('example.com'));
        $this->assertStringContainsString("  IdentityFile {$this->dir}/example.com\n  IPQoS 0\n", file_get_contents($this->dir . '/config'));
    }

    public function testRejectsValuesThatCouldInjectConfig(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new SshConfig($this->dir))->addHost('ok.com', "evil\n    ProxyCommand x", 'user');
    }

    public function testRejectsPathTraversalInAlias(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new SshConfig($this->dir))->keyPath('../id_rsa');
    }

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/ssh-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        file_put_contents($this->dir . '/config', "Host staging2\n\tHostname 1.2.3.4\nHost a.com b.com\n    User x\n");
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*'));
        rmdir($this->dir);
    }
}
