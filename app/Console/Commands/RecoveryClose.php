<?php

namespace App\Console\Commands;

use App\Backup\Recoveries;
use App\Backup\Recovery\RecoveryControl;
use App\Backup\Recovery\RecoveryRunner;
use Illuminate\Console\Command;

/**
 * `recovery:close {id} --acknowledge`: the operator closes a recovery that needs attention after repairing it by the runbook
 * (docs/10 §12). The owner closes a finished one in the app (A-BAK-15). Closing only lifts the suspension of pruning and
 * maintenance; it never deletes the previous database or any package.
 */
class RecoveryClose extends Command
{
    protected $signature = 'recovery:close {id : The recovery id} {--acknowledge : Confirm that the live database was checked by hand}';

    protected $description = 'Close a recovery that needs attention (operator, ops container only)';

    public function handle(RecoveryRunner $runner): int
    {
        if (config('ops.container') !== true) {
            $this->error('Refused: recovery:close runs only in the ops container (OPS_CONTAINER=true).');

            return self::FAILURE;
        }
        $control = RecoveryControl::find((string) $this->argument('id'));
        if ($control === null) {
            $this->error('Unknown recovery.');

            return self::FAILURE;
        }
        if (! $this->option('acknowledge')) {
            $this->error('Refused: pass --acknowledge after checking the live database by hand.');

            return self::FAILURE;
        }
        if (! in_array($control->state()['status'] ?? null, ['attention', 'awaiting_close'], true)) {
            $this->error('This recovery is not waiting to be closed.');

            return self::FAILURE;
        }
        Recoveries::leaveMaintenance();
        $runner->close($control->id);
        $this->info('Recovery '.$control->id.' closed. The previous database and the packages were left alone.');

        return self::SUCCESS;
    }
}
