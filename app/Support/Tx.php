<?php

namespace App\Support;

use App\Exceptions\Busy;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Write transactions (docs/02-ARCHITECTURE.md §9, COMMON-STANDARD §3.4): a 5 s lock timeout and a 15 s statement
 * timeout; a deadlock or serialization failure repeats the whole transaction (at most 3 attempts); a timeout becomes
 * 503 `BUSY` with nothing written. Keep hashing, file and image work outside the closure.
 */
final class Tx
{
    private const RETRY = ['40P01', '40001'];

    private const BUSY = ['55P03', '57014'];

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public static function run(Closure $work, int $attempts = 3): mixed
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(function () use ($work) {
                    DB::statement("set local lock_timeout = '5s'");
                    DB::statement("set local statement_timeout = '15s'");

                    return $work();
                });
            } catch (QueryException $e) {
                $state = self::sqlState($e);
                if (in_array($state, self::RETRY, true) && $attempt < $attempts && DB::transactionLevel() === 0) {
                    usleep(random_int(20, 80) * 1000);

                    continue;
                }
                if (in_array($state, [...self::RETRY, ...self::BUSY], true)) {
                    throw new Busy(previous: $e);
                }
                throw $e;
            }
        }
    }

    public static function sqlState(QueryException $e): ?string
    {
        $state = $e->errorInfo[0] ?? null;

        return is_string($state) ? $state : null;
    }
}
