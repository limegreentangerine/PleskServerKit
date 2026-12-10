<?php

namespace PleskServerKit\Ssh;

use RuntimeException;
use InvalidArgumentException;
use Symfony\Component\Process\Process;

/**
 * The user's ~/.ssh: one key per Host alias at ~/.ssh/<alias>, as the existing entries do.
 */
class SshConfig
{
    /**
     * Added to every new Host, matching the hand-written entries for these servers.
     */
    private const OPTIONS = [
        'IPQoS 0',
        'GSSAPIAuthentication no',
        'PubkeyAcceptedAlgorithms +ssh-rsa',
        'KexAlgorithms +diffie-hellman-group14-sha1',
        'Ciphers aes128-ctr',
    ];

    public function __construct(private string $sshDir) {}

    /**
     * Rejects anything that could break out of the key path or inject ssh config lines.
     */
    private static function safe(string $value): string
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $value) !== 1) {
            throw new InvalidArgumentException(sprintf('"%s" is not a valid SSH alias, host or user.', $value));
        }

        return $value;
    }

    public static function forCurrentUser(): self
    {
        $home = getenv('HOME') ?: ($_SERVER['HOME'] ?? '');
        if ($home === '') {
            throw new RuntimeException('HOME is not set, so ~/.ssh cannot be found.');
        }

        return new self(rtrim($home, '/') . '/.ssh');
    }

    public function hasHost(string $alias): bool
    {
        $config = $this->sshDir . '/config';
        if (!is_file($config)) {
            return false;
        }

        preg_match_all('/^\s*Host\s+(.+)$/mi', (string) file_get_contents($config), $matches);
        foreach ($matches[1] as $patterns) {
            if (in_array($alias, preg_split('/\s+/', trim($patterns)), true)) {
                return true;
            }
        }

        return false;
    }

    public function keyPath(string $alias): string
    {
        return $this->sshDir . '/' . self::safe($alias);
    }

    /**
     * Creates an ed25519 key for the alias (reusing one already on disk) and returns its public key.
     */
    public function generateKey(string $alias): string
    {
        $path = $this->keyPath($alias);

        if (!is_file($path)) {
            (new Process(['ssh-keygen', '-t', 'ed25519', '-f', $path, '-N', '', '-C', $alias]))->mustRun();
        }

        if (!is_file($path . '.pub')) {
            throw new RuntimeException(sprintf('%s exists but %s.pub does not.', $path, $path));
        }

        return trim((string) file_get_contents($path . '.pub'));
    }

    public function addHost(string $alias, string $hostname, string $user): void
    {
        $lines = [
            'Hostname ' . self::safe($hostname),
            'User ' . self::safe($user),
            'IdentityFile ' . $this->keyPath($alias),
            ...self::OPTIONS,
        ];
        $block = "\nHost " . self::safe($alias) . "\n  " . implode("\n  ", $lines) . "\n";

        file_put_contents($this->sshDir . '/config', $block, FILE_APPEND);
    }
}
