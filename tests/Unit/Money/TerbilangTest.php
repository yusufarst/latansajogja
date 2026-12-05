<?php

use App\Domain\Money\DateInWords;
use App\Domain\Money\Terbilang;

/* T-CO-02 Amounts and dates in Indonesian words for receipts and handover reports (docs/09 §3). */

test('amounts in words follow the se- rules and end in rupiah', function (int $amount, string $words) {
    expect(Terbilang::words($amount))->toBe($words);
})->with([
    [0, 'nol'],
    [1, 'satu'],
    [10, 'sepuluh'],
    [11, 'sebelas'],
    [15, 'lima belas'],
    [100, 'seratus'],
    [115, 'seratus lima belas'],
    [1_000, 'seribu'],
    [1_100, 'seribu seratus'],
    [2_011, 'dua ribu sebelas'],
    [1_000_000, 'satu juta'],
    [101_000, 'seratus satu ribu'],
    [31_302_000, 'tiga puluh satu juta tiga ratus dua ribu'],
    [2_500_000_000, 'dua miliar lima ratus juta'],
    [1_000_000_000_000, 'satu triliun'],
])->group('T-CO-02');

test('rupiah() capitalises and adds the currency', function () {
    expect(Terbilang::rupiah(31_302_000))->toBe('Tiga puluh satu juta tiga ratus dua ribu rupiah')
        ->and(Terbilang::rupiah(0))->toBe('Nol rupiah');
})->group('T-CO-02');

test('negative amounts are refused', function () {
    Terbilang::words(-5);
})->throws(InvalidArgumentException::class)->group('T-CO-02');

test('a date in words for handover reports', function () {
    expect(DateInWords::sentence('2026-12-04'))
        ->toBe('Jumat tanggal empat bulan Desember tahun dua ribu dua puluh enam');
})->group('T-CO-02');
