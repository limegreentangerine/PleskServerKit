<?php

namespace PleskServerKit\Tests\Console;

class DestroyCommandTest extends CommandTestCase
{
    private function setUpStaging(): FakePlesk
    {
        file_put_contents($this->root . '/host_inventory.yaml', "hosts:\n    staging:\n        hostname: stg\n        deploy_path: ~/site.staging.example.com\n");
        file_put_contents($this->root . '/.env.staging', "DB_DATABASE=site_staging\n");

        return $this->plesk([
            'GET domains?name=site.staging.example.com' => [['id' => 7]],
            'GET databases' => [['id' => 8, 'name' => 'other'], ['id' => 9, 'name' => 'site_staging']],
            'DELETE databases/9' => [],
            'DELETE domains/7' => [],
        ]);
    }

    public function testDeletesDatabaseThenDomainOnceTheNameIsTyped(): void
    {
        $plesk = $this->setUpStaging();
        $tester = $this->runCommand('destroy', $plesk, ['environment' => 'staging'], ['site.staging.example.com']);

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertSame(['DELETE databases/9', 'DELETE domains/7'], array_values(array_filter($plesk->calls, fn($c) => str_starts_with($c, 'DELETE'))));
    }

    public function testDeletesNothingWithoutTheTypedName(): void
    {
        $plesk = $this->setUpStaging();
        $tester = $this->runCommand('destroy', $plesk, ['environment' => 'staging'], ['yes']);

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertSame([], array_filter($plesk->calls, fn($c) => str_starts_with($c, 'DELETE')));
    }
}
