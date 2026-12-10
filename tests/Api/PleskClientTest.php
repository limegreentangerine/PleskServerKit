<?php

namespace PleskServerKit\Tests\Api;

use RuntimeException;
use PHPUnit\Framework\TestCase;
use ClassKit\Api\Response\Response;
use PleskServerKit\Api\PleskClient;

class PleskClientTest extends TestCase
{
    private function client(Response $response)
    {
        return new class($response) extends PleskClient {
            public array $sent = [];

            public function __construct(private Response $response)
            {
                parent::__construct('https://plesk.test:8443/', ['X-API-Key' => 'k']);
            }

            public function makeRequest(string $method, string $path, ?array $data = null, ?array $headers = []): Response
            {
                $this->sent = [$method, $this->buildRequestUrl($path), $data];

                return $this->response;
            }
        };
    }

    public function testReturnsDecodedBodyAndUsesApiV2Base(): void
    {
        $client = $this->client(new Response(['id' => 5, 'guid' => 'g'], 201));

        $this->assertSame(['id' => 5, 'guid' => 'g'], $client->createDomain(['name' => 'a.com']));
        $this->assertSame(['POST', 'https://plesk.test:8443/api/v2/domains', ['name' => 'a.com']], $client->sent);
    }

    public function testThrowsWithPleskMessageAndFieldErrors(): void
    {
        $client = $this->client(new Response(['code' => 0, 'message' => 'Invalid data', 'errors' => [['field' => 'name']]], 400));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Plesk POST domains failed (HTTP 400): Invalid data [{"field":"name"}]');
        $client->createDomain(['name' => '']);
    }
}
