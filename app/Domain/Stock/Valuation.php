<?php

namespace App\Domain\Stock;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Moving average by total value (BR-102, AD-10), with exact decimals: quantities have up to 3 decimals and values
 * are integer rupiah. `mulDiv(a, b, c)` = round half up (a × b ÷ c).
 */
final class Valuation
{
    /** Round half up of a × b ÷ c, for a value and two quantities. */
    public static function mulDiv(int $value, string $quantity, string $balanceQuantity): int
    {
        return BigDecimal::of($value)->multipliedBy($quantity)
            ->dividedBy($balanceQuantity, 0, RoundingMode::HalfUp)->toInt();
    }

    /** Round half up of quantity × unit cost (BR-14). */
    public static function amount(string $quantity, int $unitCost): int
    {
        return BigDecimal::of($quantity)->multipliedBy($unitCost)->toScale(0, RoundingMode::HalfUp)->toInt();
    }

    /**
     * The value a decrease of `$quantity` removes from a balance (BR-102): a share of the value, the whole value for
     * the whole balance, the whole value plus the last cost for the part beyond a positive balance, and the last
     * cost (else 0, flagged *HPP belum lengkap*) from an empty or negative balance.
     *
     * @return array{value: int, incomplete: bool} the positive value removed
     */
    public static function removal(string $balanceQuantity, int $balanceValue, ?int $lastCost, string $quantity): array
    {
        $balance = BigDecimal::of($balanceQuantity);
        $qty = BigDecimal::of($quantity);

        if ($balance->isLessThanOrEqualTo(0)) {
            return ['value' => $lastCost === null ? 0 : self::amount($quantity, $lastCost), 'incomplete' => $lastCost === null];
        }
        if ($qty->isEqualTo($balance)) {
            return ['value' => $balanceValue, 'incomplete' => false];
        }
        if ($qty->isLessThan($balance)) {
            return ['value' => self::mulDiv($balanceValue, $quantity, $balanceQuantity), 'incomplete' => false];
        }
        $rest = (string) $qty->minus($balance);

        return [
            'value' => $balanceValue + ($lastCost === null ? 0 : self::amount($rest, $lastCost)),
            'incomplete' => $lastCost === null,
        ];
    }

    /**
     * The value of an increase without its own cost (BR-104 receipt line without cost, BR-106 count increase): the
     * current average, else the last cost, else 0 flagged *HPP belum lengkap*.
     *
     * @return array{value: int, incomplete: bool}
     */
    public static function addition(string $balanceQuantity, int $balanceValue, ?int $lastCost, string $quantity): array
    {
        if (BigDecimal::of($balanceQuantity)->isGreaterThan(0)) {
            return ['value' => self::mulDiv($balanceValue, $quantity, $balanceQuantity), 'incomplete' => false];
        }

        return ['value' => $lastCost === null ? 0 : self::amount($quantity, $lastCost), 'incomplete' => $lastCost === null];
    }

    /** Average unit cost of a positive balance, else null (S-44). */
    public static function average(string $balanceQuantity, int $balanceValue): ?int
    {
        return BigDecimal::of($balanceQuantity)->isGreaterThan(0)
            ? BigDecimal::of($balanceValue)->dividedBy($balanceQuantity, 0, RoundingMode::HalfUp)->toInt()
            : null;
    }
}
