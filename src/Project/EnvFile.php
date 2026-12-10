<?php

namespace PleskServerKit\Project;

/**
 * Sets KEY=value lines in an env file, keeping every other line and comment.
 */
class EnvFile
{
    private static function quote(string $value): string
    {
        if (preg_match('/^[A-Za-z0-9._\-+\/@:~]*$/', $value) === 1) {
            return $value;
        }

        return '"' . addcslashes($value, '"\\$') . '"';
    }
    /**
     * Appends a template's keys that the file doesn't define yet; existing lines are never changed.
     * Comment lines in the template are added with them, unless already in the file.
     * Nothing is written when every key is present, or when the file doesn't exist.
     *
     * @param string[] $template lines such as "# heading", "KEY=" or "# KEY=" (commented example)
     */
    public static function addMissing(string $path, array $template): void
    {
        if (!is_file($path)) {
            return;
        }

        $content = (string) file_get_contents($path);
        $isMissingKey = fn(string $line) => preg_match('/^([A-Z0-9_]+)=/', $line, $m) === 1
            && preg_match('/^' . $m[1] . '=/m', $content) !== 1;

        if (array_filter($template, $isMissingKey) === []) {
            return;
        }

        $add = array_filter($template, fn(string $line) => str_starts_with($line, '#')
            ? !str_contains($content, $line)
            : $isMissingKey($line));

        $content .= ($content === '' || str_ends_with($content, "\n") ? '' : "\n") . "\n" . implode("\n", $add) . "\n";
        file_put_contents($path, $content);
    }

    /**
     * A key's value, or null when the file or key is missing.
     */
    public static function get(string $path, string $key): ?string
    {
        if (!is_file($path) || preg_match('/^' . preg_quote($key, '/') . '=(.*)$/m', (string) file_get_contents($path), $m) !== 1) {
            return null;
        }

        $value = trim($m[1]);

        return strlen($value) >= 2 && $value[0] === '"' && $value[-1] === '"' ? stripcslashes(substr($value, 1, -1)) : $value;
    }

    /**
     * @param array<string, string> $values
     */
    public static function set(string $path, array $values): void
    {
        $content = is_file($path) ? (string) file_get_contents($path) : '';

        foreach ($values as $key => $value) {
            $line = $key . '=' . self::quote($value);
            $pattern = '/^' . preg_quote($key, '/') . '=.*$/m';

            if (preg_match($pattern, $content) === 1) {
                $content = preg_replace_callback($pattern, fn() => $line, $content, 1);
            } else {
                $content .= ($content === '' || str_ends_with($content, "\n") ? '' : "\n") . $line . "\n";
            }
        }

        file_put_contents($path, $content);
        // It now holds credentials: owner-only. Git tracks only the exec bit, so this is no diff.
        chmod($path, 0600);
    }
}
