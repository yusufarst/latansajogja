<?php

namespace App\Domain\Money;

use Carbon\CarbonImmutable;

/** BAST/BAPB opening date: `Jumat tanggal empat bulan Desember tahun dua ribu dua puluh enam` (docs/09 §3). */
final class DateInWords
{
    private const DAYS = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

    private const MONTHS = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    /** `05 Desember 2026` (docs/09 §3 date format). */
    public static function long(string $date): string
    {
        $d = CarbonImmutable::createFromFormat('!Y-m-d', $date, 'Asia/Jakarta');

        return sprintf('%02d %s %d', $d->day, self::MONTHS[$d->month], $d->year);
    }

    /** @param  string  $date  a business date `Y-m-d` */
    public static function sentence(string $date): string
    {
        $d = CarbonImmutable::createFromFormat('!Y-m-d', $date, 'Asia/Jakarta');

        return sprintf(
            '%s tanggal %s bulan %s tahun %s',
            self::DAYS[$d->dayOfWeek],
            Terbilang::words($d->day),
            self::MONTHS[$d->month],
            Terbilang::words($d->year),
        );
    }
}
