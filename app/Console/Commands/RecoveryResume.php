<?php

namespace App\Console\Commands;

use App\Backup\Recovery\RecoveryControl;
use App\Backup\Recovery\RecoveryRunner;
use App\Backup\Redact;
use App\Ops\SystemRuns;
use Illuminate\Console\Command;
use Throwable;

/**
 * `recovery:resume`: run by `ops:work` when it starts. A recovery whose process died is still `running` in its control
 * file; it is rolled back before the cutover and rolled forward after it, decided from the real database names
 * ({@see RecoveryRunner::resume()}). Nothing here deletes anything of the live system.
 */
class RecoveryResume extends Command
{
    protected $signature = 'recovery:resume';

    protected $description = 'Resume or roll back a recovery that an ops restart interrupted';

    public function handle(RecoveryRunner $runner): int
    {
        if (config('ops.container') !== true) {
            $this->error('Refused: recovery:resume runs only in the ops container (OPS_CONTAINER=true).');

            return self::FAILURE;
        }
        $failed = false;
        foreach (RecoveryControl::all() as $state) {
            if (($state['status'] ?? null) !== 'running') {
                continue;
            }
            $this->line('Resuming recovery '.$state['id'].' (phase '.($state['phase'] ?? '?').').');
            try {
                $runner->resume((string) $state['id']);
            } catch (Throwable $e) {
                $failed = true;
                $this->error('Recovery '.$state['id'].' could not be resumed: '.Redact::message(SystemRuns::failure($e)));
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
