<?php

namespace App\Support;

/**
 * Short numeric codes people type instead of a password: the login code and
 * the attendance code. Easy ones (1111, 1234, 9876) are never handed out.
 */
final class ShortCode
{
    /** A random code of this many digits that is not too easy to guess. */
    public static function random(int $length): string
    {
        do {
            $code = str_pad((string) random_int(0, (10 ** $length) - 1), $length, '0', STR_PAD_LEFT);
        } while (self::isTooEasy($code));

        return $code;
    }

    /** Whether the code is too easy to guess: one digit repeated, or a straight run like 1234 or 9876. */
    public static function isTooEasy(string $code): bool
    {
        if (count(array_unique(str_split($code))) === 1) {
            return true;
        }

        return str_contains('0123456789', $code) || str_contains('9876543210', $code);
    }
}
