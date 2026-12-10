<?php

namespace PleskServerKit\Tests\Console;

class StatusCommandTest extends CommandTestCase
{
    private function setUpStaging(string $current): FakePlesk
    {
        file_put_contents($this->root . '/host_inventory.yaml', "hosts:\n    staging:\n        hostname: stg\n        deploy_path: ~/site.staging.example.com\n");

        return $this->plesk([
            'GET domains?name=site.staging.example.com' => [['id' => 7]],
            'GET domains/7/status' => ['status' => $current],
            'PUT domains/7/status' => [],
        ]);
    }

    public function testShowsTheCurrentStatus(): void
    {
        $plesk = $this->setUpStaging('active');
        $tester = $this->runCommand('status', $plesk, ['environment' => 'staging']);

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertStringContainsString('site.staging.example.com on s1 is active.', $tester->getDisplay());
        $this->assertNotContains('PUT domains/7/status', $plesk->calls);
    }

    public function testSuspendsOnceConfirmed(): void
    {
        $plesk = $this->setUpStaging('active');
        $tester = $this->runCommand('status', $plesk, ['environment' => 'staging', 'status' => 'suspended'], ['yes']);

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertSame(['status' => 'suspended'], $plesk->sent['PUT domains/7/status']);
    }

    public function testChangesNothingWhenNotConfirmed(): void
    {
        $plesk = $this->setUpStaging('active');
        $tester = $this->runCommand('status', $plesk, ['environment' => 'staging', 'status' => 'disabled'], ['no']);

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertNotContains('PUT domains/7/status', $plesk->calls);
    }

    public function testReactivatesWithoutAsking(): void
    {
        $plesk = $this->setUpStaging('suspended');
        $tester = $this->runCommand('status', $plesk, ['environment' => 'staging', 'status' => 'active']);

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertSame(['status' => 'active'], $plesk->sent['PUT domains/7/status']);
    }

    public function testRejectsAnUnknownStatus(): void
    {
        $plesk = $this->setUpStaging('active');
        $tester = $this->runCommand('status', $plesk, ['environment' => 'staging', 'status' => 'off']);

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertSame([], $plesk->calls);
    }
}
