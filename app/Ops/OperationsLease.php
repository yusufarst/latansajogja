<?php

namespace App\Ops;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * A held operations lock (docs/10 §10): the exclusive lock file, the PostgreSQL advisory lock and, once the schema has
 * the table, the `running` row of `ops_requests`. Release it exactly once with {@see self::release()}; the locks also
 * end with the process, so a crashed job never holds them.
 */
final class OperationsLease
{
    private bool $released = false;

    /**
     * @param  resource  $file
     */
    public function __construct(
        public readonly string $kind,
        private $file,
        private readonly string $advisoryKey,
        public readonly ?int $requestId,
        private readonly \Closure $onRelease,
    ) {}

    /** Whether the request is still `running` (an operator may end it with `ops:lock --release`). */
    public function stillRunning(): bool
    {
        if ($this->requestId === null) {
            return true;
        }

        return DB::table('ops_requests')->where('id', $this->requestId)->where('status', 'running')->exists();
    }

    /** Ends the request row (`done` or `failed`, with a message free of secrets) and gives both locks back. */
    public function release(bool $ok = true, ?string $message = null): void
    {
        if ($this->released) {
            return;
        }
        $this->released = true;
        try {
            if ($this->requestId !== null) {
                DB::table('ops_requests')->where('id', $this->requestId)->where('status', 'running')->update([
                    'status' => $ok ? 'done' : 'failed',
                    'message' => $message === null ? null : mb_substr($message, 0, 500),
                    'finished_at' => now(),
                ]);
            }
        } catch (Throwable) {
            // The row is only the record; the locks below must still be given back.
        } finally {
            try {
                DB::select('select pg_advisory_unlock(hashtextextended(?, 0))', [$this->advisoryKey]);
            } catch (Throwable) {
                // The advisory lock ends with its session anyway.
            }
            flock($this->file, LOCK_UN);
            fclose($this->file);
            ($this->onRelease)();
        }
    }
}
