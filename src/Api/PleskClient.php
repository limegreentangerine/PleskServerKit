<?php

namespace PleskServerKit\Api;

use RuntimeException;
use ClassKit\Api\Enum\ResponseType;
use ClassKit\Api\ConnectionController;
use PleskServerKit\Config\ServerConfig;

/**
 * Plesk REST API v2 client. Every call throws on a non-2xx response with Plesk's error message.
 */
class PleskClient extends ConnectionController
{
    /**
     * Creating a domain can take Plesk well over the default 10 seconds.
     */
    protected int $timeout = 120;

    /**
     * @param array<string, string> $authHeaders X-API-Key or Authorization header
     */
    public function __construct(string $serverUrl, array $authHeaders)
    {
        parent::__construct(rtrim($serverUrl, '/') . '/api/v2', ResponseType::JSON->value, $authHeaders + ['Accept' => 'application/json']);
    }

    public static function forServer(ServerConfig $config, string $server): self
    {
        $url = $config->url($server);
        $apiKey = $config->apiKey($server);

        if ($url === '' || $apiKey === '') {
            throw new RuntimeException(sprintf('Set %s and %s in .env.', $config->key($server, 'URL'), $config->key($server, 'API_KEY')));
        }

        return new self($url, ['X-API-Key' => $apiKey]);
    }

    /**
     * @return array<mixed>
     */
    public function request(string $method, string $path, ?array $data = null, bool $notFoundIsEmpty = false): array
    {
        $response = $this->makeRequest($method, $path, $data);
        if ($notFoundIsEmpty && $response->getStatusCode() === 404) {
            return [];
        }
        $body = json_decode((string) $response->getContent(), true);

        if (!$response->isSuccessful()) {
            $message = is_array($body) ? (string) ($body['message'] ?? '') : '';
            if (is_array($body) && !empty($body['errors'])) {
                $message .= ' ' . json_encode($body['errors']);
            }

            throw new RuntimeException(sprintf('Plesk %s %s failed (HTTP %d): %s', $method, $path, $response->getStatusCode(), trim($message) ?: (string) $response->getContent()));
        }

        return is_array($body) ? $body : [];
    }

    public function server(): array
    {
        return $this->request('GET', 'server');
    }

    public function clients(): array
    {
        return $this->request('GET', 'clients');
    }

    /**
     * The domain or subdomain with this name, or null if Plesk has none.
     */
    public function findDomain(string $name): ?array
    {
        return $this->request('GET', 'domains?name=' . rawurlencode($name), null, true)[0] ?? null;
    }

    /**
     * @return array{id: int, guid: string}
     */
    public function createDomain(array $domain): array
    {
        return $this->request('POST', 'domains', $domain);
    }

    /**
     * @return array{status: string} active, suspended or disabled
     */
    public function domainStatus(int $id): array
    {
        return $this->request('GET', "domains/{$id}/status");
    }

    public function setDomainStatus(int $id, string $status): array
    {
        return $this->request('PUT', "domains/{$id}/status", ['status' => $status]);
    }

    /**
     * Deletes a subscription or subdomain, with everything Plesk holds for it.
     */
    public function deleteDomain(int $id): array
    {
        return $this->request('DELETE', "domains/{$id}");
    }

    /**
     * Runs a Plesk CLI utility, e.g. cli('subscription', ['--update', 'example.com', '-shell', '/bin/sh']).
     */
    public function cli(string $utility, array $params): array
    {
        return $this->request('POST', 'cli/' . rawurlencode($utility) . '/call', ['params' => $params, 'fail_on_error' => true]);
    }

    public function phpHandlers(int $domainId): array
    {
        return $this->request('GET', "domains/{$domainId}/php/handlers");
    }

    public function setPhp(int $domainId, string $handlerId): array
    {
        return $this->request('PUT', "domains/{$domainId}/php", ['enabled' => true, 'handler_id' => $handlerId]);
    }

    public function dbServers(): array
    {
        return $this->request('GET', 'dbservers');
    }

    /**
     * @return array{id: int, guid: string}
     */
    public function createDatabase(string $name, int $domainId, int $serverId): array
    {
        return $this->request('POST', 'databases', [
            'name' => $name,
            'type' => 'mysql',
            'parent_domain' => ['id' => $domainId],
            'server_id' => $serverId,
        ]);
    }

    public function deleteDatabase(int $id): array
    {
        return $this->request('DELETE', "databases/{$id}");
    }

    public function databases(): array
    {
        return $this->request('GET', 'databases');
    }

    public function dbUsers(int $databaseId): array
    {
        return $this->request('GET', 'dbusers?dbId=' . $databaseId);
    }

    public function updateDbUser(int $userId, string $login, string $password): array
    {
        return $this->request('PUT', "dbusers/{$userId}", ['login' => $login, 'password' => $password]);
    }

    public function createDbUser(string $login, string $password, int $databaseId): array
    {
        return $this->request('POST', 'dbusers', ['login' => $login, 'password' => $password, 'database_id' => $databaseId]);
    }

    public function deleteDbUser(int $id): array
    {
        return $this->request('DELETE', "dbusers/{$id}");
    }

    /**
     * Runs a command as the subscription's system user (needs a login shell).
     *
     * @param string[] $command
     */
    public function exec(int $domainId, array $command, string $stdin = ''): array
    {
        return $this->request('POST', "domains/{$domainId}/exec", ['command' => $command, 'stdin' => $stdin, 'fail_on_error' => true]);
    }

    /**
     * @param string[] $ips
     *
     * @return array{key: string}
     */
    public function createApiKey(array $ips, string $description): array
    {
        return $this->request('POST', 'auth/keys', ['ips' => $ips, 'description' => $description]);
    }
}
