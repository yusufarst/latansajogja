<?php

namespace App\Domain\Documents;

use App\Support\Quantity;

/** Pure print formatting for document templates (COMMON-STANDARD §5.5). */
final class Format
{
    /** `31302000` → `Rp 31.302.000` with a non-breaking space after Rp. */
    public static function rupiah(int $amount): string
    {
        $sign = $amount < 0 ? '-' : '';

        return $sign.'Rp'."\u{00A0}".number_format(abs($amount), 0, ',', '.');
    }

    /** `2.000` → `2`, `1.500` → `1,5`, `1250.000` → `1.250`. */
    public static function quantity(string $quantity): string
    {
        return Quantity::format($quantity);
    }

    /** A rate such as `12.00` → `12`, `11.50` → `11,5`. */
    public static function rate(string $rate): string
    {
        if (! str_contains($rate, '.')) {
            return $rate;
        }
        $trimmed = rtrim(rtrim($rate, '0'), '.');

        return str_replace('.', ',', $trimmed === '' ? '0' : $trimmed);
    }

    /** Splits free text into its non-empty trimmed lines, so templates print each one escaped. */
    public static function lines(?string $text): array
    {
        if ($text === null || trim($text) === '') {
            return [];
        }

        return array_values(array_filter(
            array_map('trim', preg_split('/\R/u', $text) ?: []),
            fn (string $line): bool => $line !== '',
        ));
    }
}
