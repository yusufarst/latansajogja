<?php

namespace App\Console\Commands;

use App\Ops\OperationsBusy;
use App\Ops\OperationsLock;
use App\Ops\Pruner;
use App\Ops\RecoveryState;
use App\Ops\SystemRuns;
use Illuminate\Console\Command;
use Throwable;

/**
 * `app:prune` (docs/02 §13, docs/10 §5): the only code that deletes stored files. Removes the preview cache older than 7
 * days, `tmp/` older than 1 day, expired import previews, expired sessions and files no row refers to once they are older
 * than the grace period (24 hours); never a file the database refers to ({@see Pruner}). It holds the operations lock,
 * is suspended while a recovery is open and records its result in `system_runs`. A busy lock or an open recovery defers
 * it to the next night; that is not a failure.
 */
class Prune extends Command
{
    protected $signature = 'app:prune {--grace= : Minutes an unreferenced file is kept (default 1440)} {--dry-run : Report without deleting or recording}';

    protected $description = 'Delete cached, temporary, expired and unreferenced files after their grace periods';

    public function handle(OperationsLock $lock, RecoveryState $recovery): int
    {
        $grace = is_numeric($this->option('grace')) ? max(0, (int) $this->option('grace')) : (int) config('ops.prune.unreferenced_minutes');
        $dry = (bool) $this->option('dry-run');

        if ($dry) {
            $pruner = new Pruner(true, $grace);
            $pruner->run();
            $this->info(ucfirst($pruner->summary()).'.');

            return self::SUCCESS;
        }

        if ($recovery->isOpen()) {
            SystemRuns::record(SystemRuns::PRUNE, true, 'Skipped: a recovery is open.');
            $this->warn('A recovery is open: nothing was removed.');

            return self::SUCCESS;
        }

        try {
            $lease = $lock->acquire('prune');
        } catch (OperationsBusy $e) {
            SystemRuns::record(SystemRuns::PRUNE, true, 'Skipped: another operation holds the lock.');
            $this->warn($e->getMessage().' Pruning is deferred.');

            return self::SUCCESS;
        }

        $run = SystemRuns::start(SystemRuns::PRUNE);
        try {
            $pruner = new Pruner(false, $grace);
            $pruner->run();
        } catch (Throwable $e) {
            SystemRuns::finish($run, false, SystemRuns::failure($e));
            $lease->release(false, class_basename($e));
            $this->error('Pruning failed: '.class_basename($e).'.');

            return self::FAILURE;
        }
        SystemRuns::finish($run, true, ucfirst($pruner->summary()).'.');
        $lease->release(true, $pruner->summary());
        $this->info(ucfirst($pruner->summary()).'.');

        return self::SUCCESS;
    }
}
