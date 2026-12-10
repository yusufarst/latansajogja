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

    /** The recovery swapped the database: the `running` row belongs to the replaced one and is never touched again. */
    private bool $rowDetached = false;

    private bool $advisoryHeld = true;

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
        if ($this->requestId === null || $this->rowDetached) {
            return true;
        }

        return DB::table('ops_requests')->where('id', $this->requestId)->where('status', 'running')->exists();
    }

    /**
     * Before a database swap (docs/10 §9 step 11): the advisory lock and the `running` row live in the database that is
     * about to be renamed away, so the advisory lock is given up and the row is left to that database. The exclusive lock file
     * stays held, so nothing else can start.
     */
    public function detachDatabase(): void
    {
        if (! $this->advisoryHeld) {
            return;
        }
        $this->rowDetached = true;
        $this->advisoryHeld = false;
        try {
            DB::select('select pg_advisory_unlock(hashtextextended(?, 0))', [$this->advisoryKey]);
        } catch (Throwable) {
            // It ends with the session when the connection is dropped.
        }
    }

    /** After the swap (or its undo): takes the advisory lock again, on the connection of whichever database is live now. */
    public function reattachDatabase(): bool
    {
        if ($this->advisoryHeld) {
            return true;
        }
        $this->advisoryHeld = (bool) DB::selectOne('select pg_try_advisory_lock(hashtextextended(?, 0)) as ok', [$this->advisoryKey])->ok;

        return $this->advisoryHeld;
    }

    /**
     * Gives the locks back without writing anything, as the death of the process would. Only the recovery tests use it, to
     * simulate a crash inside one PHP process; a real crash needs no call because the kernel releases both locks.
     */
    public function abandon(): void
    {
        if ($this->released) {
            return;
        }
        $this->released = true;
        try {
            if ($this->advisoryHeld) {
                DB::select('select pg_advisory_unlock(hashtextextended(?, 0))', [$this->advisoryKey]);
            }
        } catch (Throwable) {
            // Ends with the session.
        }
        flock($this->file, LOCK_UN);
        fclose($this->file);
        ($this->onRelease)();
    }

    /** Ends the request row (`done` or `failed`, with a message free of secrets) and gives both locks back. */
    public function release(bool $ok = true, ?string $message = null): void
    {
        if ($this->released) {
            return;
        }
        $this->released = true;
        try {
            if ($this->requestId !== null && ! $this->rowDetached) {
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
                if ($this->advisoryHeld) {
                    DB::select('select pg_advisory_unlock(hashtextextended(?, 0))', [$this->advisoryKey]);
                }
            } catch (Throwable) {
                // The advisory lock ends with its session anyway.
            }
            flock($this->file, LOCK_UN);
            fclose($this->file);
            ($this->onRelease)();
        }
    }
}
