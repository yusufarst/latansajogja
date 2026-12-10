<?php

namespace App\Backup;

use App\Models\BackupPackage;
use App\Ops\BackupUnavailable;
use App\Ops\PreMigrationBackup;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * The real binding of {@see PreMigrationBackup} (docs/10 §4, §8.2, T-DP-03): `app:migrate` runs on a populated production
 * database only with a verified *Sebelum migrasi* package of this release, at most N minutes old, on the volume; or one is
 * made and verified now. `app:migrate` already holds the operations lock, so the package is built without taking it again.
 */
final class PackagePreMigrationBackup implements PreMigrationBackup
{
    public function __construct(private readonly BackupService $service) {}

    public function verifiedWithin(string $release, int $minutes): bool
    {
        if (! Schema::hasTable('backup_packages')) {
            return false;
        }
        $package = BackupPackage::query()
            ->where('kind', 'pre_migration')->where('state', 'verified')->whereNull('removed_at')
            ->where('release', $release)->where('verified_at', '>=', CarbonImmutable::now()->subMinutes($minutes))
            ->orderByDesc('id')->first();

        return $package !== null && BackupCatalog::fileMatches($package);
    }

    public function makeAndVerify(string $release): void
    {
        if (! Schema::hasTable('backup_recipients') || ! Schema::hasTable('backup_packages')) {
            throw new BackupUnavailable('Belum ada kunci pemulihan: tabel cadangan belum ada, jadi paket Sebelum migrasi tidak bisa dibuat.');
        }
        try {
            $this->service->runLocked('pre_migration');
        } catch (Refusal $e) {
            throw new BackupUnavailable($e->userMessage(), previous: $e);
        } catch (Throwable $e) {
            throw new BackupUnavailable(BackupService::reason($e), previous: $e);
        }
    }
}
