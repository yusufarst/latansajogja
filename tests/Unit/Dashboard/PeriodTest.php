<?php

use App\Domain\Dashboard\Period;

/* T-DASH-01 the period of the owner's Beranda and its comparison span (docs/04 §8.2): the same elapsed span of the previous period. */

test('T-DASH-01 the month to date compares with the same days of the previous month', function () {
    $p = Period::resolve('bulan', '2026-12-04');
    expect([$p->from, $p->to, $p->previousFrom, $p->previousTo])->toBe(['2026-12-01', '2026-12-04', '2026-11-01', '2026-11-04']);
})->group('T-DASH-01');

test('T-DASH-01 the quarter to date compares with the previous quarter (1 Jul to 4 Sep for 4 Des)', function () {
    $p = Period::resolve('kuartal', '2026-12-04');
    expect([$p->from, $p->to, $p->previousFrom, $p->previousTo])->toBe(['2026-10-01', '2026-12-04', '2026-07-01', '2026-09-04']);
    $q1 = Period::resolve('kuartal', '2026-02-15');
    expect([$q1->from, $q1->previousFrom, $q1->previousTo])->toBe(['2026-01-01', '2025-10-01', '2025-11-15']);
})->group('T-DASH-01');

test('T-DASH-01 the year to date compares with the previous year', function () {
    $p = Period::resolve('tahun', '2026-12-04');
    expect([$p->from, $p->to, $p->previousFrom, $p->previousTo])->toBe(['2026-01-01', '2026-12-04', '2025-01-01', '2025-12-04']);
})->group('T-DASH-01');

test('T-DASH-01 an end date that the previous month lacks never overflows, and an unknown key means the month', function () {
    $p = Period::resolve('bulan', '2026-03-31');
    expect([$p->previousFrom, $p->previousTo])->toBe(['2026-02-01', '2026-02-28']);
    $leap = Period::resolve('tahun', '2028-02-29');
    expect($leap->previousTo)->toBe('2027-02-28');
    expect(Period::resolve('minggu', '2026-12-04')->key)->toBe('bulan')->and(Period::resolve(null, '2026-12-04')->key)->toBe('bulan');
})->group('T-DASH-01');
