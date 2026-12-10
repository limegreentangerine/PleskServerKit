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
