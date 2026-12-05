<?php

namespace App\Support;

/** Quantities in Indonesian notation: `2.500` stored → `2,5`; `1250.000` → `1.250` (docs/04 §12). */
final class Quantity
{
    public static function format(string $quantity): string
    {
        [$whole, $fraction] = array_pad(explode('.', $quantity, 2), 2, '');
        $whole = ltrim($whole, '0') ?: '0';
        $grouped = strrev(implode('.', str_split(strrev($whole), 3)));
        $fraction = rtrim($fraction, '0');

        return $fraction === '' ? $grouped : $grouped.','.$fraction;
    }
}
