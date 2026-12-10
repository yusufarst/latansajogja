<?php

namespace App\Console\Commands;

use App\Backup\BackupService;
use App\Backup\OpsQueue;
use App\Backup\Recovery\RecoveryRunner;
use App\Backup\Redact;
use App\Backup\Refusal;
use App\Ops\OperationsBusy;
use App\Ops\SystemRuns;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * `ops:request {id}`: carries out one request the owner queued in `ops_requests` (docs/10 §9, §10): a backup (A-BAK-03) or a
 * recovery (A-BAK-14). `ops:work` starts it in its own process. It only does the fixed operation named by the request's
 * kind, takes the operations lock, and ends the request row with the outcome.
 */
class OpsRequest extends Command
{
    protected $signature = 'ops:request {id : The ops_requests row}';

    protected $description = 'Run one queued owner request (backup or recovery); ops container only';

    public function handle(BackupService $backups, RecoveryRunner $recoveries): int
    {
        if (config('ops.container') !== true) {
            $this->error('Refused: ops:request runs only in the ops container (OPS_CONTAINER=true).');

            return self::FAILURE;
        }
        $id = (int) $this->argument('id');
        $row = DB::table('ops_requests')->where('id', $id)->first();
        if ($row === null || $row->status !== 'queued') {
            return self::SUCCESS;
        }
        $payload = json_decode((string) $row->payload, true) ?: [];

        try {
            $outcome = match ($row->kind) {
                'backup' => $backups->run((string) ($payload['kind'] ?? 'manual'), $row->requested_by === null ? null : (int) $row->requested_by, $id)->state,
                'recovery' => $recoveries->run((string) ($payload['recovery'] ?? ''), $id),
                default => throw new \RuntimeException('Unknown request kind.'),
            };
            if (in_array($outcome, ['failed', 'rolled_back', 'attention'], true)) {
                $this->error("The recovery ended as {$outcome}; its control file says why.");

                return self::FAILURE;
            }
        } catch (OperationsBusy $e) {
            OpsQueue::markFailed($id, $e->getMessage());
            if ($row->kind === 'backup') {
                SystemRuns::record(SystemRuns::BACKUP, false, $e->getMessage());
            }
            $this->warn($e->getMessage());

            return 75;
        } catch (Refusal $e) {
            OpsQueue::markFailed($id, $e->userMessage());
            $this->error($e->userMessage());

            return self::FAILURE;
        } catch (Throwable $e) {
            OpsQueue::markFailed($id, Redact::message(SystemRuns::failure($e)));
            $this->error('Request failed: '.Redact::message(SystemRuns::failure($e)));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
