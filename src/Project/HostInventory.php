<?php

namespace PleskServerKit\Project;

use RuntimeException;

/**
 * Sets keys inside one host block of a Deployer host_inventory.yaml.
 * Edits lines in place rather than dumping YAML, so the file's formatting is kept.
 */
class HostInventory
{
    /**
     * @param array<string, string> $values
     */
    public static function set(string $path, string $stage, array $values): void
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

        foreach ($values as $key => $value) {
            $found = false;
            for ($i = $start + 1; $i < $end; $i++) {
                if (preg_match('/^(\s+)' . preg_quote($key, '/') . ':/', $lines[$i], $m) === 1 && $m[1] === $childIndent) {
                    $lines[$i] = $childIndent . $key . ': ' . $value;
                    $found = true;
                    break;
                }
            }

            if (!$found) {
                array_splice($lines, $start + 1, 0, [$childIndent . $key . ': ' . $value]);
                $end++;
            }
        }

        file_put_contents($path, implode("\n", $lines));
    }
}
