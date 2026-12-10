<?php

namespace PleskServerKit\Tests\Project;

use RuntimeException;
use PHPUnit\Framework\TestCase;
use PleskServerKit\Project\HostInventory;

class HostInventoryTest extends TestCase
{
    private const YAML = <<<'YAML'
hosts:
    staging:
        hostname: staging2
        stage: staging
        deploy_path: ~/old.uats2.co.uk

    production:
        hostname:
        stage: production
        deploy_path:
        npm_path: /opt/plesk/node/26/bin

YAML;

    public function testSetsKeysOnlyInTheGivenStage(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'yaml');
        file_put_contents($file, self::YAML);

        HostInventory::set($file, 'production', ['hostname' => 'example.com', 'deploy_path' => '~/example.com']);

        $expected = str_replace(
            ["        hostname:\n        stage: production\n        deploy_path:\n"],
            ["        hostname: example.com\n        stage: production\n        deploy_path: ~/example.com\n"],
            self::YAML,
        );
        $this->assertSame($expected, file_get_contents($file));
        unlink($file);
    }

    public function testAddsMissingKeyToTheBlock(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'yaml');
        file_put_contents($file, "hosts:\n    staging:\n        stage: staging\n");

        HostInventory::set($file, 'staging', ['hostname' => 'staging2']);

        $this->assertSame("hosts:\n    staging:\n        hostname: staging2\n        stage: staging\n", file_get_contents($file));
        unlink($file);
    }

    public function testThrowsForMissingStage(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'yaml');
        file_put_contents($file, self::YAML);

        $this->expectException(RuntimeException::class);
        try {
            HostInventory::set($file, 'uat', ['hostname' => 'x']);
        } finally {
            unlink($file);
        }
    }
}
