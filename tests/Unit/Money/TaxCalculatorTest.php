<?php

use App\Domain\Money\TaxCalculator;
use App\Domain\Money\TaxSettings;
use App\Enums\TaxMode;

/* T-CO-02 Tax calculator fixtures (BR-20–BR-23); the BR-22 worked example is asserted exactly. */

function pkp(string $rounding = 'half_up', string $rate = '12.00', int $num = 11, int $den = 12): TaxSettings
{
    return new TaxSettings(true, $rate, $num, $den, $rounding);
}

test('the worked example: exclusive tax on Rp 28.200.000', function () {
    $r = TaxCalculator::compute(28_200_000, TaxMode::Exclusive, pkp());

    expect([$r->subtotal, $r->dpp, $r->ppn, $r->total, $r->showsDpp])
        ->toBe([28_200_000, 25_850_000, 3_102_000, 31_302_000, true]);
})->group('T-CO-02');

test('the inclusive mirror of the worked example gives the same DPP and PPN', function () {
    $r = TaxCalculator::compute(31_302_000, TaxMode::Inclusive, pkp());

    expect([$r->subtotal, $r->dpp, $r->ppn, $r->total])->toBe([31_302_000, 25_850_000, 3_102_000, 31_302_000]);
})->group('T-CO-02');

test('no tax, or a non-PKP company, adds nothing and shows no DPP', function () {
    foreach ([[TaxMode::None, pkp()], [TaxMode::Exclusive, TaxSettings::nonPkp()], [TaxMode::Inclusive, TaxSettings::nonPkp()]] as [$mode, $settings]) {
        $r = TaxCalculator::compute(1_234_567, $mode, $settings);
        expect([$r->dpp, $r->ppn, $r->total, $r->showsDpp])->toBe([null, 0, 1_234_567, false]);
    }
})->group('T-CO-02');

test('rounding edges follow the company rounding mode per document', function (int $subtotal, TaxMode $mode, string $rounding, array $expected) {
    $r = TaxCalculator::compute($subtotal, $mode, pkp($rounding));

    expect([$r->dpp, $r->ppn, $r->total])->toBe($expected);
})->with([
    'exclusive 6 half up' => [6, TaxMode::Exclusive, 'half_up', [6, 1, 7]],
    'exclusive 6 down' => [6, TaxMode::Exclusive, 'down', [5, 0, 6]],
    'exclusive 1 half up' => [1, TaxMode::Exclusive, 'half_up', [1, 0, 1]],
    'exclusive 0' => [0, TaxMode::Exclusive, 'half_up', [0, 0, 0]],
    'inclusive 100 half up' => [100, TaxMode::Inclusive, 'half_up', [83, 10, 100]],
    // JOGJA-GAP-025 (J-09, awaiting the tax adviser, Q-04): PPN = round(DPP × r); the rupiah of difference stays in the price.
    'inclusive 100 down' => [100, TaxMode::Inclusive, 'down', [82, 9, 100]],
    'inclusive 1.500.008 half up' => [1_500_008, TaxMode::Inclusive, 'half_up', [1_238_746, 148_650, 1_500_008]],
    'inclusive 1.500.019 half up' => [1_500_019, TaxMode::Inclusive, 'half_up', [1_238_754, 148_650, 1_500_019]],
    'inclusive 111 exact' => [111, TaxMode::Inclusive, 'half_up', [92, 11, 111]],
])->group('T-CO-02');

test('inclusive PPN is always the rounded rate on the DPP, as for an exclusive price, and the rest of the price is the base', function () {
    foreach (['half_up', 'down'] as $rounding) {
        foreach (range(1, 3000) as $subtotal) {
            $r = TaxCalculator::compute($subtotal, TaxMode::Inclusive, pkp($rounding));
            // round(DPP × 12 / 100) in integers: half up adds 50 before dividing, down does not.
            $expected = intdiv($r->dpp * 12 + ($rounding === 'half_up' ? 50 : 0), 100);
            expect($r->ppn)->toBe($expected, "{$rounding} {$subtotal}")->and($r->total)->toBe($subtotal)
                ->and($r->subtotal - $r->ppn)->toBeGreaterThanOrEqual(0);
        }
    }
})->group('T-CO-02');

test('a factor of 1/1 computes PPN on the subtotal and hides the DPP line', function () {
    $r = TaxCalculator::compute(1_000_000, TaxMode::Exclusive, pkp('half_up', '11.00', 1, 1));

    expect([$r->dpp, $r->ppn, $r->total, $r->showsDpp])->toBe([1_000_000, 110_000, 1_110_000, false]);
})->group('T-CO-02');

test('a negative subtotal is refused', function () {
    TaxCalculator::compute(-1, TaxMode::Exclusive, pkp());
})->throws(InvalidArgumentException::class)->group('T-CO-02');
