<?php

use App\Domain\Stock\Valuation;

/* T-STK-01 moving-average valuation (BR-102): the worked examples are asserted exactly. */

test('the BR-102 worked example: 10 pcs worth 20.000, receive 5 @ 2.600, deliver 4 removes 8.800', function () {
    // 10 pcs worth 20.000 + 5 @ 2.600 → 15 pcs worth 33.000.
    $quantity = '15';
    $value = 20_000 + Valuation::amount('5', 2_600);
    expect($value)->toBe(33_000);

    $removed = Valuation::removal($quantity, $value, 2_600, '4');
    expect($removed)->toBe(['value' => 8_800, 'incomplete' => false])
        ->and($value - $removed['value'])->toBe(24_200);
})->group('T-STK-01');

test('the non-divisible example: 3 pcs worth 10.000, issue 1 = 3.333, then issue 2 = 6.667', function () {
    $first = Valuation::removal('3', 10_000, null, '1');
    expect($first['value'])->toBe(3_333);
    $second = Valuation::removal('2', 10_000 - 3_333, null, '2');
    expect($second['value'])->toBe(6_667);
})->group('T-STK-01');

test('mulDiv rounds half up with exact decimals', function () {
    expect(Valuation::mulDiv(10_000, '1', '6'))->toBe(1_667)
        ->and(Valuation::mulDiv(5, '1', '2'))->toBe(3)
        ->and(Valuation::mulDiv(1_000, '0.333', '1'))->toBe(333)
        ->and(Valuation::mulDiv(100, '0.005', '1'))->toBe(1)
        ->and(Valuation::amount('2.5', 1_001))->toBe(2_503);
})->group('T-STK-01');

test('a removal beyond a positive balance takes the whole value and the last cost for the rest', function () {
    expect(Valuation::removal('2', 5_000, 3_000, '5'))->toBe(['value' => 14_000, 'incomplete' => false])
        ->and(Valuation::removal('2', 5_000, null, '5'))->toBe(['value' => 5_000, 'incomplete' => true]);
})->group('T-STK-01');

test('a removal from an empty or negative balance uses the last cost, else 0 flagged HPP belum lengkap', function () {
    expect(Valuation::removal('0', 0, 2_500, '2'))->toBe(['value' => 5_000, 'incomplete' => false])
        ->and(Valuation::removal('-1', -2_500, 2_500, '1'))->toBe(['value' => 2_500, 'incomplete' => false])
        ->and(Valuation::removal('0', 0, null, '2'))->toBe(['value' => 0, 'incomplete' => true]);
})->group('T-STK-01');

test('an increase without its own cost uses the average, else the last cost, else 0 flagged', function () {
    expect(Valuation::addition('3', 10_000, 4_000, '1'))->toBe(['value' => 3_333, 'incomplete' => false])
        ->and(Valuation::addition('0', 0, 4_000, '1.5'))->toBe(['value' => 6_000, 'incomplete' => false])
        ->and(Valuation::addition('-2', -8_000, null, '1'))->toBe(['value' => 0, 'incomplete' => true])
        ->and(Valuation::average('3', 10_000))->toBe(3_333)
        ->and(Valuation::average('0', 0))->toBeNull();
})->group('T-STK-01');
