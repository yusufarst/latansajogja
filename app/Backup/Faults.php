<?php

namespace App\Backup;

use Closure;
use RuntimeException;

/**
 * Fault injection for the recovery tests (T-BAK-05): a named point in the code that a test can make fail. Production
 * never arms a point, and outside the `testing` environment {@see self::check()} does nothing at all.
 */
final class Faults
{
    /** @var array<string, Closure|true> */
    private static array $armed = [];

    /** Makes `$point` throw `$error` (a RuntimeException by default), or run the closure, the next time it is reached. */
    public static function arm(string $point, Closure|true $action = true): void
    {
        self::$armed[$point] = $action;
    }

    public static function reset(): void
    {
        self::$armed = [];
    }

    public static function check(string $point): void
    {
        if (self::$armed === [] || ! app()->environment('testing') || ! isset(self::$armed[$point])) {
            return;
        }
        $action = self::$armed[$point];
        unset(self::$armed[$point]);
        if ($action instanceof Closure) {
            $action($point);

            return;
        }
        throw new RuntimeException("Injected fault at {$point}");
    }
}
