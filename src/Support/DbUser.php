<?php

namespace PleskServerKit\Support;

/**
 * Database user names: the domain's first label, "_", then up to 12 random characters.
 */
class DbUser
{
    /**
     * MySQL's user name limit.
     */
    private const MAX_LENGTH = 32;

    public static function forDomain(string $domain): string
    {
        $label = preg_replace('/[^a-z0-9]+/', '_', strtolower(explode('.', preg_replace('/^www\./i', '', $domain))[0]));
        $label = substr(trim($label, '_'), 0, self::MAX_LENGTH - 2);
        $chars = 'abcdefghijklmnopqrstuvwxyz0123456789';
        $random = '';

        for ($i = min(12, self::MAX_LENGTH - strlen($label) - 1); $i > 0; $i--) {
            $random .= $chars[random_int(0, strlen($chars) - 1)];
        }

        return $label . '_' . $random;
    }
}
