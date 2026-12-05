<?php

namespace App\Domain\Money;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/** BR-14: line amount = round half up (quantity × unit price), quantities with at most 3 decimals. */
final class LineAmount
{
    /** The largest line amount accepted (below 2^53, so the browser computes the same integer). */
    public const MAX = 999_999_999_999_999;

    public static function of(string $quantity, int $unitPrice): int
    {
        if (preg_match('/^\d{1,11}(\.\d{1,3})?$/', $quantity) !== 1 || $unitPrice < 0) {
            throw new InvalidArgumentException('A quantity has at most 11 digits and 3 decimals; a price is never negative.');
        }
        $amount = BigDecimal::of($quantity)->multipliedBy($unitPrice)->toScale(0, RoundingMode::HalfUp);
        if ($amount->isGreaterThan(self::MAX)) {
            throw new InvalidArgumentException('The line amount is too large.');
        }

        return $amount->toInt();
    }
}
