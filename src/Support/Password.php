<?php

namespace PleskServerKit\Support;

/**
 * Random passwords that pass Plesk's strength check and need no quoting in .env files.
 */
class Password
{
    private const SETS = ['abcdefghijkmnopqrstuvwxyz', 'ABCDEFGHJKLMNPQRSTUVWXYZ', '23456789', '-_.+'];

    public static function generate(int $length = 24): string
    {
        $all = implode('', self::SETS);
        // One from each set, then fill and shuffle.
        $chars = array_map(fn(string $set) => $set[random_int(0, strlen($set) - 1)], self::SETS);

        while (count($chars) < $length) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }

        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }

        return implode('', $chars);
    }
}
