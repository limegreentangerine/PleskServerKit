<?php

namespace PleskServerKit\Tests\Config;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use PleskServerKit\Config\ServerConfig;

class ServerConfigTest extends TestCase
{
    private static string $file;

    private function config(string $env): ServerConfig
    {
        self::$file = tempnam(sys_get_temp_dir(), 'env');
        file_put_contents(self::$file, $env);

        $config = new class extends ServerConfig {
            protected static ?array $fileValues = null;

            protected static function envPath(): string
            {
                return ServerConfigTest::path();
            }
        };
        // The anonymous class is the same class on every call, so clear its cached file values.
        \Closure::bind(fn() => static::$fileValues = null, null, $config::class)();

        return $config;
    }

    public static function path(): string
    {
        return self::$file;
    }

    public function testReadsNamedServerSettings(): void
    {
        $config = $this->config("PLESK_SERVERS= staging2, cloud-3 ,\nPLESK_CLOUD_3_URL=https://cloud3:8443/\nPLESK_CLOUD_3_API_KEY=k\nPLESK_ALLOWED_IPS=203.0.113.10,198.51.100.20\n");

        $this->assertSame(['staging2', 'cloud-3'], $config->servers());
        $this->assertSame('https://cloud3:8443', $config->url('cloud-3'));
        $this->assertSame('k', $config->apiKey('cloud-3'));
        $this->assertSame('', $config->sshHost('staging2'));
        $this->assertSame(['203.0.113.10', '198.51.100.20'], $config->allowedIps());
    }

    public function testRejectsInvalidAllowedIp(): void
    {
        $config = $this->config("PLESK_ALLOWED_IPS=203.0.113.10,not-an-ip\n");

        $this->expectException(InvalidArgumentException::class);
        $config->allowedIps();
    }

    protected function tearDown(): void
    {
        @unlink(self::$file);
    }
}
