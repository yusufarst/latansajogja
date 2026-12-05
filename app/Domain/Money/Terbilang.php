<?php

namespace App\Domain\Money;

use InvalidArgumentException;

/** Amounts in Indonesian words, capitalised and ending in *rupiah* (docs/02 §7, docs/09 §3). */
final class Terbilang
{
    private const ONES = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan'];

    private const SCALES = [1_000_000_000_000 => 'triliun', 1_000_000_000 => 'miliar', 1_000_000 => 'juta'];

    /** `Rp 31.302.000` → `Tiga puluh satu juta tiga ratus dua ribu rupiah`. */
    public static function rupiah(int $amount): string
    {
        return ucfirst(self::words($amount)).' rupiah';
    }

    /** Lower-case words without the currency: 0 → `nol`. */
    public static function words(int $n): string
    {
        if ($n < 0) {
            throw new InvalidArgumentException('Terbilang needs a non-negative amount.');
        }
        if ($n >= 1_000_000_000_000_000) {
            throw new InvalidArgumentException('Terbilang supports amounts below one thousand trillion.');
        }
        if ($n === 0) {
            return 'nol';
        }

        $parts = [];
        foreach (self::SCALES as $scale => $name) {
            if ($n >= $scale) {
                $parts[] = self::belowThousand(intdiv($n, $scale)).' '.$name;
                $n %= $scale;
            }
        }
        if ($n >= 1000) {
            $thousands = intdiv($n, 1000);
            $parts[] = $thousands === 1 ? 'seribu' : self::belowThousand($thousands).' ribu';
            $n %= 1000;
        }
        if ($n > 0) {
            $parts[] = self::belowThousand($n);
        }

        return implode(' ', $parts);
    }

    private static function belowThousand(int $n): string
    {
        $parts = [];
        $hundreds = intdiv($n, 100);
        if ($hundreds > 0) {
            $parts[] = $hundreds === 1 ? 'seratus' : self::ONES[$hundreds].' ratus';
        }
        $rest = $n % 100;
        if ($rest >= 20) {
            $parts[] = self::ONES[intdiv($rest, 10)].' puluh';
            if ($rest % 10 > 0) {
                $parts[] = self::ONES[$rest % 10];
            }
        } elseif ($rest >= 12) {
            $parts[] = self::ONES[$rest - 10].' belas';
        } elseif ($rest === 11) {
            $parts[] = 'sebelas';
        } elseif ($rest === 10) {
            $parts[] = 'sepuluh';
        } elseif ($rest > 0) {
            $parts[] = self::ONES[$rest];
        }

        return implode(' ', $parts);
    }
}
