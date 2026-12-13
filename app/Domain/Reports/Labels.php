<?php

namespace App\Domain\Reports;

/** Words and date formats the reports share. */
final class Labels
{
    private const MONTHS = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    /** `2026-05` → `Mei 2026`. */
    public static function month(string $yearMonth): string
    {
        return self::MONTHS[(int) substr($yearMonth, 5, 2)].' '.substr($yearMonth, 0, 4);
    }

    /** `2026-05-31` → `31-05-2026` (docs/04 §12). */
    public static function date(string $date): string
    {
        return substr($date, 8, 2).'-'.substr($date, 5, 2).'-'.substr($date, 0, 4);
    }

    /** `2026-05-01` … `2026-05-31` → `01-05-2026 sampai 31-05-2026`. */
    public static function range(string $from, string $to): string
    {
        return self::date($from).' sampai '.self::date($to);
    }
}
