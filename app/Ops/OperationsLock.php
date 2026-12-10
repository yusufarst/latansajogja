<?php

namespace App\Ops;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

/**
 * The operations lock of docs/10 §10: one backup, migration, recovery, drill, prune or deployment at a time.
 *
 * Three layers, taken in this order and all refused without waiting, so a second request answers
 * *Proses lain sedang berjalan* at once:
 *  1. an exclusive `flock` on the file of `config('ops.lock_file')`, which Kasir Latansa's ops worker takes too when both
 *     applications mount the same host directory, so a job of either app blocks the other's;
 *  2. a PostgreSQL session advisory lock, one job at a time inside this app across containers;
 *  3. a `running` row in `ops_requests`, kept unique by a partial unique index, which records the job and which
 *     the owner and the operator can read. Its table may not exist yet while `app:migrate` creates the schema, so the
 *     first two layers carry the exclusion until then.
 *
 * Because the advisory lock is held, a `running` row found at the start belongs to a process that died, and is closed as
 * `failed`. A process holds at most one lease; a nested request in the same process is refused like any other.
 */
final class OperationsLock
{
    private static ?string $heldBy = null;

    /**
     * `request_id` promotes the queued `ops_requests` row of an owner's request (S20) to the running row instead of inserting
     * a new one.
     *
     * @param  array{requested_by?: int|null, release?: string|null, holder?: string|null, payload?: array<string, mixed>|null, expires_at?: \DateTimeInterface|null, request_id?: int|null}  $context
     *
     * @throws OperationsBusy
     */
    public function acquire(string $kind, array $context = []): OperationsLease
    {
        if (self::$heldBy !== null) {
            throw new OperationsBusy('process');
        }
        $file = $this->openLockFile();
        if (! flock($file, LOCK_EX | LOCK_NB)) {
            fclose($file);
            throw new OperationsBusy('file');
        }

        $key = (string) config('ops.advisory_key');
        try {
            $held = (bool) DB::selectOne('select pg_try_advisory_lock(hashtextextended(?, 0)) as ok', [$key])->ok;
        } catch (Throwable $e) {
            $this->giveUp($file);
            throw $e;
        }
        if (! $held) {
            $this->giveUp($file);
            throw new OperationsBusy('database');
        }

        try {
            $requestId = $this->recordRunning($kind, $context);
        } catch (OperationsBusy $e) {
            $this->unlockAdvisory($key);
            $this->giveUp($file);
            throw $e;
        } catch (Throwable $e) {
            $this->unlockAdvisory($key);
            $this->giveUp($file);
            throw $e;
        }

        self::$heldBy = $kind;

        return new OperationsLease($kind, $file, $key, $requestId, function (): void {
            self::$heldBy = null;
        });
    }

    /**
     * Runs `$work` under the lock and ends the request row with its outcome: `done` when it returns, `failed` when it
     * throws (the exception goes on).
     *
     * @template T
     *
     * @param  callable(OperationsLease): T  $work
     * @return T
     *
     * @throws OperationsBusy
     */
    public function run(string $kind, callable $work, array $context = []): mixed
    {
        $lease = $this->acquire($kind, $context);
        try {
            $result = $work($lease);
        } catch (Throwable $e) {
            $lease->release(false, class_basename($e));
            throw $e;
        }
        $lease->release();

        return $result;
    }

    /** True while this process holds a lease. */
    public static function held(): bool
    {
        return self::$heldBy !== null;
    }

    /** @return resource */
    private function openLockFile()
    {
        $path = (string) config('ops.lock_file');
        $directory = dirname($path);
        if (! is_dir($directory) && ! @mkdir($directory, 0775, true) && ! is_dir($directory)) {
            throw new RuntimeException('The operations lock directory cannot be created.');
        }
        $file = @fopen($path, 'c');
        if ($file === false) {
            throw new RuntimeException('The operations lock file cannot be opened.');
        }

        return $file;
    }

    /** @param  resource  $file */
    private function giveUp($file): void
    {
        flock($file, LOCK_UN);
        fclose($file);
    }

    private function unlockAdvisory(string $key): void
    {
        try {
            DB::select('select pg_advisory_unlock(hashtextextended(?, 0))', [$key]);
        } catch (Throwable) {
            // Ends with the session.
        }
    }

    /** @param  array<string, mixed>  $context */
    private function recordRunning(string $kind, array $context): ?int
    {
        if (! Schema::hasTable('ops_requests')) {
            return null;
        }
        try {
            return DB::transaction(function () use ($kind, $context): int {
                // The advisory lock is ours, so a row still `running` was left by a process that died.
                DB::table('ops_requests')->where('status', 'running')->update([
                    'status' => 'failed',
                    'message' => 'Terhenti: prosesnya berakhir sebelum selesai.',
                    'finished_at' => now(),
                ]);

                if (isset($context['request_id'])) {
                    $promoted = DB::update(
                        "update ops_requests set status = 'running', holder = ?, release = coalesce(?, release), started_at = ?,
                            payload = coalesce(payload, '{}'::jsonb) || ?::jsonb where id = ? and status = 'queued'",
                        [
                            $context['holder'] ?? gethostname().':'.getmypid(),
                            $context['release'] ?? null,
                            now(),
                            json_encode($context['payload'] ?? new \stdClass, JSON_THROW_ON_ERROR),
                            $context['request_id'],
                        ],
                    );
                    if ($promoted !== 1) {
                        throw new RuntimeException('The queued request is no longer waiting.');
                    }

                    return (int) $context['request_id'];
                }

                return (int) DB::table('ops_requests')->insertGetId([
                    'kind' => $kind,
                    'status' => 'running',
                    'requested_by' => $context['requested_by'] ?? null,
                    'release' => $context['release'] ?? null,
                    'holder' => $context['holder'] ?? gethostname().':'.getmypid(),
                    'payload' => isset($context['payload']) ? json_encode($context['payload'], JSON_THROW_ON_ERROR) : null,
                    'expires_at' => $context['expires_at'] ?? null,
                    'started_at' => now(),
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            throw new OperationsBusy('request');
        }
    }
}
