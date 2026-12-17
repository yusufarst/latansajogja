<?php

namespace App\Backup;

use App\Models\BackupPackage;
use App\Models\BackupRecipient;
use App\Ops\SystemRuns;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * *Sehat*, *Perlu perhatian* or *Gagal* of S-76 with the reason (docs/10 §6), from one list of reasons that Beranda's *Perlu
 * perhatian* reads too (docs/05 §6), so the page and the dashboard never disagree. A reason is `failed` when something
 * the owner relied on did not happen (a backup failed, a recovery needs the operator) and `attention` when it is still
 * possible to act in time (no key, an old external copy, a low disk, a recovery waiting to be closed). Reads only.
 */
final class BackupHealth
{
    /**
     * @return list<array{key: string, level: 'failed'|'attention', text: string, production_only: bool}>
     */
    public static function reasons(): array
    {
        $out = [];
        $latest = SystemRuns::latest();
        $hours = (int) config('ops.attention_backup_hours');

        if (config('ops.container') === true && app()->isProduction() && config('ops.lock_file_configured') !== true) {
            $out[] = ['key' => 'ops_lock_unshared', 'level' => 'attention', 'text' => 'Kunci operasi tidak dibagi dengan Kasir', 'production_only' => true];
        }
        // The recovery key blocks every backup until it exists (docs/10 §6), in every environment.
        if (Schema::hasTable('backup_recipients') && BackupRecipient::active() === null) {
            $out[] = ['key' => 'backup_no_key', 'level' => 'attention', 'text' => 'Belum ada kunci pemulihan. Tanpa kunci tidak ada cadangan yang dibuat.', 'production_only' => false];
        }
        if (self::failedBackupRun() !== null) {
            $out[] = ['key' => 'backup_failed', 'level' => 'failed', 'text' => 'Cadangan terakhir gagal', 'production_only' => false];
        } else {
            $last = self::lastBackup();
            if ($last === null || $last->lt(now()->subHours($hours))) {
                $out[] = ['key' => 'backup_missing', 'level' => 'attention', 'text' => "Belum ada cadangan dalam {$hours} jam terakhir", 'production_only' => true];
            }
        }

        $copy = self::externalCopy();
        if ($copy['state'] === 'old') {
            $out[] = ['key' => 'external_copy_old', 'level' => 'attention', 'text' => 'Salinan eksternal terakhir '.$copy['days'].' hari lalu', 'production_only' => true];
        } elseif ($copy['state'] === 'never') {
            $out[] = ['key' => 'external_copy_never', 'level' => 'attention', 'text' => 'Belum ada salinan eksternal yang dikonfirmasi', 'production_only' => true];
        }

        $disk = self::disk();
        if ($disk['low']) {
            $out[] = ['key' => 'backup_disk_low', 'level' => 'attention', 'text' => 'Ruang disk cadangan menipis: sisa '.Volume::format($disk['free']), 'production_only' => true];
        }

        foreach (Recoveries::open() as $recovery) {
            $status = (string) ($recovery['status'] ?? 'attention');
            if ($status === 'attention') {
                $out[] = ['key' => 'recovery_attention', 'level' => 'failed', 'text' => 'Pemulihan perlu tindakan operator', 'production_only' => false];
            } elseif ($status === 'awaiting_close') {
                $out[] = ['key' => 'recovery_awaiting_close', 'level' => 'attention', 'text' => 'Pemulihan menunggu penutupan: backup terjadwal ditangguhkan', 'production_only' => false];
            }
        }

        $offsite = $latest[SystemRuns::OFFSITE_COPY] ?? null;
        if ($offsite !== null && ! $offsite->ok && ! SystemRuns::isCarriedOver($offsite)) {
            $out[] = ['key' => 'run_failed_'.SystemRuns::OFFSITE_COPY, 'level' => 'attention', 'text' => SystemRuns::LABELS[SystemRuns::OFFSITE_COPY].' terakhir gagal', 'production_only' => false];
        }

        return $out;
    }

    /**
     * The newest failed `backup` run when it is not superseded by a newer verified package on the volume.
     *
     * @return object{task: string, ok: bool, finished_at: string, message: string|null}|null
     */
    public static function failedBackupRun(): ?object
    {
        $run = SystemRuns::latest()[SystemRuns::BACKUP] ?? null;
        if ($run === null || $run->ok || SystemRuns::isCarriedOver($run)) {
            return null;
        }
        $package = Schema::hasTable('backup_packages') ? BackupCatalog::newest() : null;
        if ($package !== null && $package->created_at->gt(Carbon::parse($run->finished_at))) {
            return null;
        }

        return $run;
    }

    /**
     * The newest backup that exists (docs/10 §8.2: *no verified package newer than 26 hours*): the newest successful run,
     * or the newest verified package still on the volume, whichever is later. After a restore the database knows no run
     * of the package it came from (the run finished after its own dump), but the package is in the catalog (LJ-024).
     */
    public static function lastBackup(): ?CarbonInterface
    {
        $run = SystemRuns::lastSuccess(SystemRuns::BACKUP);
        $package = Schema::hasTable('backup_packages') ? BackupCatalog::newest()?->created_at : null;
        if ($run === null || $package === null) {
            return $run ?? $package;
        }

        return $package->gt($run) ? $package : $run;
    }

    /**
     * The overall health for the page: `failed` beats `attention` beats `healthy`. Reasons that only matter in production
     * (a backup is expected there only) are left out elsewhere, so a development installation reads *Sehat* without a scheduler.
     *
     * @return array{level: 'healthy'|'attention'|'failed', label: string, reasons: list<array{key: string, level: string, text: string}>}
     */
    public static function summary(): array
    {
        $production = app()->isProduction();
        $reasons = array_values(array_filter(self::reasons(), fn (array $r) => $production || ! $r['production_only']));
        $level = in_array('failed', array_column($reasons, 'level'), true) ? 'failed' : ($reasons === [] ? 'healthy' : 'attention');

        return [
            'level' => $level,
            'label' => ['healthy' => 'Sehat', 'attention' => 'Perlu perhatian', 'failed' => 'Gagal'][$level],
            'reasons' => array_map(fn (array $r) => ['key' => $r['key'], 'level' => $r['level'], 'text' => $r['text']], $reasons),
        ];
    }

    /**
     * The newest external copy the owner confirmed (matched the package and was confirmed, docs/10 §7).
     * `none`: no verified package exists yet, so nothing is waiting to be copied; `never`: packages exist and no copy was
     * confirmed; `old`: the newest confirmed copy is older than the limit (7 days); `ok` otherwise.
     *
     * @return array{state: 'none'|'never'|'old'|'ok', days: int|null, last: string|null}
     */
    public static function externalCopy(): array
    {
        if (! Schema::hasTable('backup_packages') || BackupCatalog::newest() === null) {
            return ['state' => 'none', 'days' => null, 'last' => null];
        }
        $last = BackupPackage::query()->whereNotNull('copy_confirmed_at')->max('copy_confirmed_at');
        if ($last === null) {
            return ['state' => 'never', 'days' => null, 'last' => null];
        }
        $at = Carbon::parse($last);
        $days = (int) floor(now()->diffInDays($at, true));

        return ['state' => $days > (int) config('ops.offsite.attention_days') ? 'old' : 'ok', 'days' => $days, 'last' => $at->toIso8601String()];
    }

    /**
     * The disk rule of docs/10 §8.2: low when the free share is under the limit or the free space is under 3 × the newest package.
     *
     * @return array{free: int, total: int, percent: float, low: bool}
     */
    public static function disk(): array
    {
        $free = Volume::freeBytes();
        $total = max(Volume::totalBytes(), 1);
        $percent = round($free / $total * 100, 1);
        $newest = (int) (BackupCatalog::newest()?->size_bytes ?? 0);
        $low = $percent < (float) config('ops.backups.keep_free_percent')
            || ($newest > 0 && $free < (int) config('ops.backups.keep_free_multiple') * $newest);

        return ['free' => $free, 'total' => $total, 'percent' => $percent, 'low' => $low];
    }
}
