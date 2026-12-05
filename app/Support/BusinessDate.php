<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/** Business dates are calendar dates in WIB (docs/02 §7); timestamps stay UTC. */
final class BusinessDate
{
    public const TIMEZONE = 'Asia/Jakarta';

    /** Today in WIB as `Y-m-d`. */
    public static function today(): string
    {
        return CarbonImmutable::now(self::TIMEZONE)->toDateString();
    }

    public static function isFuture(string $date): bool
    {
        return $date > self::today();
    }
}
