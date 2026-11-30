<?php

namespace Core\Helpers;

/**
 * Class Password
 *
 * Password hashing and temporary password generation.
 *
 * @package Core\Helpers
 */
class Password
{
    // No look-alike characters (0/O, 1/l/I) so temp passwords are easy to read out
    private const UPPER = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    private const LOWER = 'abcdefghijkmnopqrstuvwxyz';
    private const DIGITS = '23456789';
    private const SYMBOLS = '@#$%&*?';

    /**
     * Random password with at least one upper, lower, digit and symbol
     *
     * @param int $length
     * @return string
     */
    public static function temporary(int $length = 12): string
    {
        $pick = fn (string $set) => $set[random_int(0, strlen($set) - 1)];
        $all = self::UPPER . self::LOWER . self::DIGITS . self::SYMBOLS;

        $chars = [$pick(self::UPPER), $pick(self::LOWER), $pick(self::DIGITS), $pick(self::SYMBOLS)];

        while (count($chars) < $length) {
            $chars[] = $pick($all);
        }

        // Fisher-Yates shuffle with a CSPRNG
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }

        return implode('', $chars);
    }

    /**
     * Bcrypt hash used across the app
     *
     * @param string $password
     * @return string
     */
    public static function hash(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    }
}
