<?php

namespace App\Console\Commands;

use App\Ops\OperationsBusy;
use App\Ops\OperationsLock;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `ops:lock`: the operator checks the operations lock before merging a release pull request (`--status`) and may hold it
 * around a deployment from the ops container's terminal (docs/10 §10, §11).
 *
 * The lock is a running process: it takes the same three layers as every job ({@see OperationsLock}: the lock file
 * shared with Kasir Latansa's ops worker, the PostgreSQL advisory lock and the `ops_requests` row), prints
 * `LOCK_ACQUIRED`, and holds them until `--ttl` seconds pass, the process gets SIGTERM or SIGINT, or another invocation
 * runs `ops:lock --release`. A crashed holder frees everything with its process. A busy lock prints `LOCK_BUSY` and exits
 * 75, so a script can wait and retry. `--status` prints `FREE`, `HELD …` when a process holds the lock, or `STALE …` when a
 * `running` row is left that no process holds (a job that died, or a restored database that carried over the row of the
 * backup it was made by); both answer exit 75. `--clear-stale` closes such rows the safe way
 * ({@see OperationsLock::clearStale()}): only when it gets the lock file and the advisory lock itself, so never while a
 * job of either app runs.
 *
 * Only the ops container runs it. `--release` ends this command's own kind of lock (`deploy`), never a backup, migration
 * or recovery.
 */
#[Signature('ops:lock {--ttl=1800 : Seconds to hold the lock at most} {--wait=0 : Seconds to wait for a busy lock} {--release : Release a lock held by another ops:lock} {--status : Print whether the lock is held} {--clear-stale : Close running rows that no process holds}')]
#[Description('Hold the operations lock for a deployment until released or the time-to-live ends')]
class OpsLock extends Command
{
    public const KIND = 'deploy';

    /** The exit code of a busy lock (EX_TEMPFAIL). */
    public const BUSY = 75;

    private bool $stop = false;

    public function handle(OperationsLock $lock): int
    {
        if (config('ops.container') !== true) {
            $this->error('Refused: ops:lock runs only in the ops container (OPS_CONTAINER=true).');

            return self::FAILURE;
        }
        if ($this->option('status')) {
            return $this->status();
        }
        if ($this->option('release')) {
            return $this->releaseOther();
        }
        if ($this->option('clear-stale')) {
            try {
                $this->line('CLEARED '.$lock->clearStale());
            } catch (OperationsBusy $e) {
                $this->line('LOCK_BUSY '.$e->getMessage());

                return self::BUSY;
            }

            return self::SUCCESS;
        }

        $ttl = max(1, min(7200, (int) $this->option('ttl')));
        $deadline = microtime(true) + max(0, (int) $this->option('wait'));
        while (true) {
            try {
                $lease = $lock->acquire(self::KIND, ['expires_at' => now()->addSeconds($ttl), 'payload' => ['ttl' => $ttl]]);
                break;
            } catch (OperationsBusy $e) {
                if (microtime(true) >= $deadline) {
                    $this->line('LOCK_BUSY '.$e->getMessage());

                    return self::BUSY;
                }
                sleep(1);
            }
        }

        $this->trapSignals();
        $this->line('LOCK_ACQUIRED request='.($lease->requestId ?? 'none').' ttl='.$ttl);
        $until = microtime(true) + $ttl;
        $why = 'ttl';
        while (true) {
            if ($this->stop) {
                $why = 'signal';
                break;
            }
            if (microtime(true) >= $until) {
                break;
            }
            if (! $lease->stillRunning()) {
                $why = 'released';
                break;
            }
            usleep(500_000);
        }
        $lease->release(true, "released: {$why}");
        $this->line("LOCK_RELEASED {$why}");

        return self::SUCCESS;
    }

    private function status(): int
    {
        $fileHeld = OperationsLock::fileHeld();
        $advisoryHeld = OperationsLock::advisoryHeld();
        $row = Schema::hasTable('ops_requests')
            ? DB::table('ops_requests')->where('status', 'running')->first(['kind', 'release', 'started_at'])
            : null;

        if ($row === null) {
            if ($fileHeld) {
                $this->line('HELD kind=unknown (file)');

                return self::BUSY;
            }
            if ($advisoryHeld) {
                $this->line('HELD kind=unknown (database)');

                return self::BUSY;
            }
            $this->line('FREE');

            return self::SUCCESS;
        }

        if ($fileHeld || $advisoryHeld) {
            $this->line("HELD kind={$row->kind} since={$row->started_at}");

            return self::BUSY;
        }

        $this->line("STALE kind={$row->kind} since={$row->started_at} (no process holds the lock; ops:lock --clear-stale closes it)");

        return self::BUSY;
    }

    private function releaseOther(): int
    {
        if (! Schema::hasTable('ops_requests')) {
            $this->line('RELEASED 0');

            return self::SUCCESS;
        }
        $n = DB::table('ops_requests')->where('status', 'running')->where('kind', self::KIND)
            ->update(['status' => 'done', 'message' => 'released: ops:lock --release', 'finished_at' => now()]);
        $this->line("RELEASED {$n}");

        return self::SUCCESS;
    }

    private function trapSignals(): void
    {
        if (! function_exists('pcntl_async_signals')) {
            return;
        }
        pcntl_async_signals(true);
        foreach ([SIGTERM, SIGINT] as $signal) {
            pcntl_signal($signal, function () {
                $this->stop = true;
            });
        }
    }
}
