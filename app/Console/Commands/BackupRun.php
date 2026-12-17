<?php

namespace App\Console\Commands;

use App\Backup\BackupService;
use App\Backup\Offsite;
use App\Backup\PackageBuilder;
use App\Backup\Redact;
use App\Backup\Refusal;
use App\Models\BackupPackage;
use App\Ops\OperationsBusy;
use App\Ops\RecoveryState;
use App\Ops\SystemRuns;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

/**
 * `backup:run` (docs/10 §8.2): builds and verifies one package under the operations lock. The schedule runs it daily at
 * 02:30 WIB with `--scheduled`, and again at 03:30 and 05:30 with `--if-missing`, which does nothing when today's package
 * exists (it only repeats an off-site copy that has not succeeded). Every outcome lands in `system_runs`.
 */
class BackupRun extends Command
{
    protected $signature = 'backup:run {--kind=manual : daily, weekly, monthly, manual, pre_migration or pre_recovery} {--scheduled : The kind follows the date in WIB} {--if-missing : With --scheduled: only when no backup succeeded since the latest 02:00 WIB}';

    protected $description = 'Make, encrypt and verify a backup package (ops container only)';

    public function handle(BackupService $service, RecoveryState $recovery): int
    {
        if (config('ops.container') !== true) {
            $this->error('Refused: backup:run runs only in the ops container (OPS_CONTAINER=true).');

            return self::FAILURE;
        }
        if ($recovery->isOpen()) {
            SystemRuns::record(SystemRuns::BACKUP_SKIPPED, true, 'Pemulihan menunggu penutupan: backup terjadwal ditangguhkan.');
            $this->warn('Pemulihan menunggu penutupan: backup terjadwal ditangguhkan.');

            return self::SUCCESS;
        }
        $scheduled = (bool) $this->option('scheduled');
        if ($scheduled && $this->option('if-missing') && $this->doneToday()) {
            Offsite::run();
            $this->info('Today\'s backup exists; nothing to do.');

            return self::SUCCESS;
        }
        $kind = $scheduled ? PackageBuilder::scheduledKind(CarbonImmutable::now()) : str_replace('-', '_', (string) $this->option('kind'));
        if (! in_array($kind, BackupPackage::KINDS, true)) {
            $this->error('Unknown kind.');

            return self::FAILURE;
        }

        try {
            $package = $service->run($kind);
        } catch (OperationsBusy $e) {
            SystemRuns::record(SystemRuns::BACKUP_SKIPPED, false, $e->getMessage());
            $this->warn($e->getMessage());

            return 75;
        } catch (Refusal $e) {
            $this->error($e->userMessage());

            return self::FAILURE;
        } catch (Throwable $e) {
            $this->error('Backup failed: '.Redact::message(SystemRuns::failure($e)));

            return self::FAILURE;
        }
        $this->info("Backup {$package->file_name} verified.");

        return self::SUCCESS;
    }

    /** Whether a backup succeeded since the latest 02:00 WIB: before 02:00 the previous day's run is still today's. */
    private function doneToday(): bool
    {
        $last = SystemRuns::lastSuccess(SystemRuns::BACKUP);
        $now = CarbonImmutable::now('Asia/Jakarta');
        $since = $now->startOfDay()->addHours(2);
        if ($since->greaterThan($now)) {
            $since = $since->subDay();
        }

        return $last !== null && $last >= $since;
    }
}
