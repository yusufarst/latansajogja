<?php

namespace App\Backup;

use App\Models\BackupPackage;
use App\Ops\OperationsBusy;
use App\Ops\OperationsLease;
use App\Ops\OperationsLock;
use App\Ops\SystemRuns;
use App\Support\Activity;
use Throwable;

/**
 * Runs a backup under the operations lock (docs/10 §10, T-BAK-06) and does what follows a verified package: prune by
 * retention, then the optional off-site copy. The outcome is a `system_runs` row (task `backup`) that feeds *Perlu
 * perhatian*; a failure leaves no package and says why.
 */
final class BackupService
{
    public function __construct(private readonly OperationsLock $lock) {}

    /**
     * @param  int|null  $requestId  the queued `ops_requests` row this run fulfils
     *
     * @throws OperationsBusy when another job holds the lock
     */
    public function run(string $kind, ?int $userId = null, ?int $requestId = null): BackupPackage
    {
        $lease = $this->lock->acquire('backup', [
            'requested_by' => $userId,
            'request_id' => $requestId,
            'release' => (string) config('app.version'),
            'payload' => ['kind' => $kind],
        ]);
        try {
            $package = $this->runLocked($kind, $userId, $lease);
        } catch (Throwable $e) {
            $lease->release(false, self::reason($e));
            throw $e;
        }
        $lease->release(true, $package->file_name);

        return $package;
    }

    /** The caller holds the operations lock (`app:migrate`, the recovery's safety backup, {@see self::run()}). */
    public function runLocked(string $kind, ?int $userId = null, ?OperationsLease $lease = null): BackupPackage
    {
        $run = SystemRuns::start(SystemRuns::BACKUP);
        try {
            $builder = new PackageBuilder(fn (string $step, int $index) => OpsProgress::set($lease?->requestId, 'backup', PackageBuilder::STEPS, $index));
            $package = $builder->build($kind, $userId);
        } catch (Throwable $e) {
            SystemRuns::finish($run, false, self::reason($e));
            throw $e;
        }
        SystemRuns::finish($run, true, $package->file_name);
        Activity::log('A-BAK-03', $package, ['kind' => [null, $package->kind], 'sha256' => [null, $package->sha256]], userId: $userId);

        // After a verified package only: retention, then the optional off-site copy. Neither may fail the backup.
        try {
            Retention::prune();
            SystemRuns::record(SystemRuns::RETENTION, true);
        } catch (Throwable $e) {
            SystemRuns::record(SystemRuns::RETENTION, false, 'Pemangkasan retensi gagal: '.self::reason($e));
        }
        Offsite::run();

        return $package;
    }

    /** What is stored and shown when a run fails: the contract message for a refusal, else a redacted one-liner. */
    public static function reason(Throwable $e): string
    {
        if ($e instanceof Refusal) {
            return $e->userMessage();
        }

        return Redact::message(SystemRuns::failure($e));
    }
}
