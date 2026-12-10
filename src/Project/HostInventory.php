<?php

namespace PleskServerKit\Project;

use RuntimeException;

/**
 * Reads and sets keys inside one host block of a Deployer host_inventory.yaml.
 * Edits lines in place rather than dumping YAML, so the file's formatting is kept.
 */
class HostInventory
{
    /**
     * @return array{string[], int, int, string} the file's lines, the block's first line and end, and its keys' indent
     */
    private static function block(string $path, string $stage): array
    {
        if (!is_file($path)) {
            throw new RuntimeException(sprintf('%s not found.', $path));
        }

        $lines = explode("\n", (string) file_get_contents($path));
        $start = null;
        $indent = 0;

        foreach ($lines as $i => $line) {
            if (preg_match('/^(\s+)' . preg_quote($stage, '/') . ':\s*$/', $line, $m) === 1) {
                $start = $i;
                $indent = strlen($m[1]);
                break;
            }
        }

        if ($start === null) {
            throw new RuntimeException(sprintf('No "%s" host block in %s.', $stage, $path));
        }

        // The block runs until the next line indented at or below the stage key.
        $end = $start + 1;
        $childIndent = str_repeat(' ', $indent + 4);
        while ($end < count($lines) && (trim($lines[$end]) === '' || strlen($lines[$end]) - strlen(ltrim($lines[$end])) > $indent)) {
            if (trim($lines[$end]) !== '' && $end === $start + 1) {
                $childIndent = substr($lines[$end], 0, strlen($lines[$end]) - strlen(ltrim($lines[$end])));
            }
            $end++;
        }

        return [$lines, $start, $end, $childIndent];
    }

    private static function find(array $lines, int $start, int $end, string $childIndent, string $key): ?int
    {
        for ($i = $start + 1; $i < $end; $i++) {
            if (preg_match('/^(\s+)' . preg_quote($key, '/') . ':/', $lines[$i], $m) === 1 && $m[1] === $childIndent) {
                return $i;
            }
        }

        return null;
    }

    /**
     * A key's value in the stage's block ('' when blank, null when absent).
     *
     * @throws RuntimeException when the file or the stage's block is missing
     */
    public static function get(string $path, string $stage, string $key): ?string
    {
        [$lines, $start, $end, $childIndent] = self::block($path, $stage);
        $i = self::find($lines, $start, $end, $childIndent, $key);
        if ($i === null) {
            return null;
        }

        $value = trim(substr(ltrim($lines[$i]), strlen($key) + 1));

        return strlen($value) >= 2 && in_array($value[0], ['"', "'"], true) && $value[-1] === $value[0] ? substr($value, 1, -1) : $value;
    }

    /**
     * @param array<string, string> $values
     */
    public static function set(string $path, string $stage, array $values): void
    {
        [$lines, $start, $end, $childIndent] = self::block($path, $stage);

        foreach ($values as $key => $value) {
            $i = self::find($lines, $start, $end, $childIndent, $key);

            if ($i !== null) {
                $lines[$i] = $childIndent . $key . ': ' . $value;
            } else {
                array_splice($lines, $start + 1, 0, [$childIndent . $key . ': ' . $value]);
                $end++;
            }
        }

        file_put_contents($path, implode("\n", $lines));
    }
}
