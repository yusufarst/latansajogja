<?php

namespace App\Domain\Money;

use App\Enums\TaxMode;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * BR-22 per document, never per line, with exact rationals and the company's rounding mode (docs/02 §7).
 *
 * - exclusive: DPP = round(S × f); PPN = round(DPP × r); total = S + PPN
 * - inclusive: total = S; DPP = round(round(S ÷ (1 + r × f)) × f); PPN = round(DPP × r), as for an exclusive price; the
 *   price without PPN is S − PPN, so a rupiah of rounding difference stays in the price, never in the PPN (JOGJA-GAP-025,
 *   decision J-09, a conservative default awaiting the tax adviser, Q-04)
 * - none, or a non-PKP company: total = S, no DPP or PPN
 */
final class TaxCalculator
{
    public static function compute(int $subtotal, TaxMode $mode, TaxSettings $settings): TaxResult
    {
        if ($subtotal < 0) {
            throw new InvalidArgumentException('The subtotal is never negative.');
        }
        if ($mode === TaxMode::None || ! $settings->isPkp) {
            return new TaxResult($subtotal, null, 0, $subtotal, false);
        }

        $rate = BigRational::of($settings->rate)->dividedBy(100);
        $factor = BigRational::of($settings->numerator.'/'.$settings->denominator);
        $rounding = $settings->rounding === 'down' ? RoundingMode::Down : RoundingMode::HalfUp;
        $round = fn (BigRational $x): int => $x->toScale(0, $rounding)->toBigInteger()->toInt();
        $showsDpp = $settings->numerator !== $settings->denominator;

        if ($mode === TaxMode::Exclusive) {
            $dpp = $round(BigRational::of($subtotal)->multipliedBy($factor));
            $ppn = $round(BigRational::of($dpp)->multipliedBy($rate));

            return new TaxResult($subtotal, $dpp, $ppn, $subtotal + $ppn, $showsDpp);
        }

        $base = $round(BigRational::of($subtotal)->dividedBy($rate->multipliedBy($factor)->plus(1)));
        $dpp = $round(BigRational::of($base)->multipliedBy($factor));
        $ppn = $round(BigRational::of($dpp)->multipliedBy($rate));

        return new TaxResult($subtotal, $dpp, $ppn, $subtotal, $showsDpp);
    }
}
