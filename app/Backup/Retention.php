<?php

namespace App\Backup;

use App\Models\BackupPackage;
use App\Ops\RecoveryState;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Which packages stay on the volume (docs/10 §8.2, T-BAK-02): the newest 7 daily, 4 weekly (Sunday) and 12 monthly (1st of
 * the month) packages; manual, pre-migration and pre-recovery packages for 30 days. The newest verified package and the
 * packages an open recovery uses are never removed. Pruning is called only after a new package was verified, and is
 * suspended while a recovery is open.
 */
final class Retention
{
    /**
     * @param  Collection<int, BackupPackage>  $present  verified packages, newest first
     * @param  list<string>  $protected  file names of packages that must stay (an open recovery's)
     * @return array{keep: Collection<int, BackupPackage>, prune: Collection<int, BackupPackage>}
     */
    public static function plan(Collection $present, CarbonInterface $now, array $protected = []): array
    {
        $limits = (array) config('ops.backups.retention');
        $keep = [];
        if (($newest = $present->first()) !== null) {
            $keep[$newest->id] = true;
        }
        foreach (['daily', 'weekly', 'monthly'] as $kind) {
            foreach ($present->where('kind', $kind)->take((int) $limits[$kind]) as $package) {
                $keep[$package->id] = true;
            }
        }
        $cut = CarbonImmutable::instance($now)->subDays((int) $limits['kept_days']);
        foreach ($present->whereIn('kind', ['manual', 'pre_migration', 'pre_recovery']) as $package) {
            if ($package->created_at >= $cut) {
                $keep[$package->id] = true;
            }
        }
        foreach ($present->whereIn('file_name', $protected) as $package) {
            $keep[$package->id] = true;
        }

        return [
            'keep' => $present->filter(fn (BackupPackage $p) => isset($keep[$p->id]))->values(),
            'prune' => $present->reject(fn (BackupPackage $p) => isset($keep[$p->id]))->values(),
        ];
    }

    /**
     * Removes what the plan allows and returns it. Call only after a new verified package exists; does nothing while a
     * recovery is open.
     *
     * @return Collection<int, BackupPackage>
     */
    public static function prune(?CarbonInterface $now = null): Collection
    {
        if (app(RecoveryState::class)->isOpen()) {
            return new Collection;
        }
        $present = BackupCatalog::present();
        $plan = self::plan($present, $now ?? CarbonImmutable::now(), Recoveries::protectedPackageNames());
        foreach ($plan['prune'] as $package) {
            @unlink(Volume::packagePath($package->file_name));
            @unlink(BackupCatalog::sidecarPath($package->file_name));
            $package->forceFill(['removed_at' => now()])->save();
        }

        return $plan['prune'];
    }
}
