<?php

namespace PleskServerKit\Config;

/**
 * Reads environment variables, falling back to the site's .env file when the
 * variable isn't in the process environment (nothing loads .env for the CLI).
 */
abstract class Env
{
    protected static ?array $fileValues = null;

    protected static function get(string $key, string $default = ''): string
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);

        if (is_string($value) && $value !== '') {
            return $value;
        }

        return static::fileValues()[$key] ?? $default;
    }

    /**
     * The site's .env, beside public/ (DIR_BASE), where install writes the keys.
     */
    protected static function envPath(): string
    {
        return dirname(DIR_BASE) . '/.env';
    }

    protected static function fileValues(): array
    {
        if (static::$fileValues !== null) {
            return static::$fileValues;
        }

        static::$fileValues = [];
        $lines = is_readable(static::envPath()) ? file(static::envPath(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : false;

        foreach ($lines ?: [] as $line) {
            $line = trim($line);

            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                continue;
            }

            [$name, $value] = explode('=', $line, 2);
            $name = trim(preg_replace('/^export\s+/', '', trim($name)));
            $value = trim($value);

            if (strlen($value) >= 2 && in_array($value[0], ['"', "'"], true) && $value[-1] === $value[0]) {
                $value = substr($value, 1, -1);
            }

            static::$fileValues[$name] = $value;
        }

        return static::$fileValues;
    }
}
