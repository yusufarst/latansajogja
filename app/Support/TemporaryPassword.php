<?php

namespace App\Support;

/** Temporary passwords for new users and owner resets: shown once, stored only as a hash (T-USR-01). */
final class TemporaryPassword
{
    /** No 0/O, 1/l/I: read aloud or typed from a phone screen without mistakes. */
    private const ALPHABET = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public static function generate(int $length = 14): string
    {
        $out = '';
        $max = strlen(self::ALPHABET) - 1;
        for ($i = 0; $i < $length; $i++) {
            $out .= self::ALPHABET[random_int(0, $max)];
        }

        return $out;
    }
}
