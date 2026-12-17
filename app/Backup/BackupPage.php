<?php

namespace App\Backup;

use App\Backup\Recovery\RecoveryControl;
use App\Models\BackupPackage;
use App\Models\BackupRecipient;
use App\Models\User;
use App\Ops\SystemRuns;
use App\Support\Copy;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * What S-76 Backup & Pemulihan shows (docs/04 §S-76, docs/10 §6): the key, the packages with their copy states, what is
 * running, the recoveries and the uploads. Read from the database and the backups volume only; it starts nothing. The page
 * polls it with a partial Inertia reload, so it is cheap and holds no secret: only public recipients and fingerprints.
 */
final class BackupPage
{
    public const RECOVERY_STATUS = [
        'queued' => 'Menunggu dijalankan',
        'running' => 'Sedang berjalan',
        'awaiting_close' => 'Menunggu penutupan',
        'closed' => 'Ditutup',
        'failed' => 'Gagal, data tidak berubah',
        'rolled_back' => 'Gagal, data dikembalikan',
        'attention' => 'Perlu tindakan operator',
        'rehearsal_done' => 'Latihan selesai',
    ];

    /** @return array<string, mixed> */
    public static function props(Request $request): array
    {
        $user = $request->user();
        $confirmedAt = (int) $request->session()->get('auth.password_confirmed_at', 0);
        $window = 300;

        return [
            'health' => BackupHealth::summary(),
            'recipient' => self::recipient(),
            'packages' => self::packages(),
            'running' => self::running(),
            'lastBackup' => self::lastBackup(),
            'offsite' => ['configured' => Offsite::configured(), 'last' => self::lastRun(SystemRuns::OFFSITE_COPY)],
            'externalCopy' => self::externalCopy(),
            'disk' => self::disk(),
            'recoveries' => self::recoveries(),
            'uploads' => self::uploads($user),
            'maintenance' => Recoveries::maintenance() !== null,
            'schedule' => ['time' => (string) config('ops.backups.schedule_at'), 'zone' => 'WIB'],
            'limits' => [
                'chunkBytes' => (int) config('ops.backups.chunk_bytes'),
                'downloadMinutes' => (int) config('ops.backups.download_minutes'),
                'passwordMinutes' => (int) ($window / 60),
            ],
            'passwordConfirmedUntil' => $confirmedAt > 0 && time() - $confirmedAt < $window ? ($confirmedAt + $window) * 1000 : null,
        ];
    }

    /** @return array{fingerprint: string, createdAt: string}|null */
    private static function recipient(): ?array
    {
        if (! Schema::hasTable('backup_recipients')) {
            return null;
        }
        $active = BackupRecipient::active();

        return $active === null ? null : ['fingerprint' => $active->fingerprint, 'createdAt' => $active->created_at->toIso8601String()];
    }

    /** @return list<array<string, mixed>> */
    private static function packages(): array
    {
        if (! Schema::hasTable('backup_packages')) {
            return [];
        }
        $ids = BackupRecipient::query()->pluck('fingerprint', 'id');

        return BackupPackage::query()->whereNull('removed_at')->orderByDesc('created_at')->orderByDesc('id')->limit(80)->get()
            ->map(fn (BackupPackage $p) => [
                'id' => $p->id,
                'kind' => $p->kind,
                'kindLabel' => BackupPackage::KIND_LABELS[$p->kind] ?? $p->kind,
                'state' => $p->state,
                'fileName' => $p->file_name,
                'sizeBytes' => $p->size_bytes === null ? null : (int) $p->size_bytes,
                'sha256' => $p->sha256,
                'createdAt' => $p->created_at->toIso8601String(),
                'verifiedAt' => $p->verified_at?->toIso8601String(),
                'keyFingerprint' => $p->recipient_fingerprint ?? ($ids[$p->recipient_id] ?? null),
                'copyState' => $p->copy_state,
                'copyMethod' => $p->copy_method,
                'copyMatchedAt' => $p->copy_matched_at?->toIso8601String(),
                'copyConfirmedAt' => $p->copy_confirmed_at?->toIso8601String(),
                'offsiteAt' => $p->offsite_at?->toIso8601String(),
                'filePresent' => $p->state === 'verified' && BackupCatalog::fileMatches($p),
                'counts' => $p->summary,
            ])->all();
    }

    /** The request being waited for or run (backup or recovery), with its step list. @return array<string, mixed>|null */
    private static function running(): ?array
    {
        if (! Schema::hasTable('ops_requests')) {
            return null;
        }
        $row = DB::table('ops_requests')->whereIn('status', ['queued', 'running'])->orderByDesc('id')->first();
        if ($row === null) {
            return null;
        }
        $payload = json_decode((string) $row->payload, true) ?: [];

        return [
            'id' => (int) $row->id,
            'kind' => $row->kind,
            'status' => $row->status,
            'progress' => $payload['progress'] ?? null,
            'startedAt' => $row->started_at,
            'recovery' => $payload['recovery'] ?? null,
        ];
    }

    /** @return array{ok: bool, finishedAt: string|null, message: string|null}|null */
    private static function lastBackup(): ?array
    {
        $failed = BackupHealth::failedBackupRun();
        if ($failed !== null) {
            return [
                'ok' => false,
                'finishedAt' => $failed->finished_at === null ? null : (string) $failed->finished_at,
                'message' => $failed->message,
            ];
        }

        $at = BackupHealth::lastBackup();
        if ($at === null) {
            return null;
        }

        $run = SystemRuns::latest()[SystemRuns::BACKUP] ?? null;
        $package = Schema::hasTable('backup_packages') ? BackupCatalog::newest() : null;
        $message = $package !== null && ($run === null || ! $run->ok || $package->created_at->gte(Carbon::parse($run->finished_at)))
            ? $package->file_name
            : $run?->message;

        return [
            'ok' => true,
            'finishedAt' => $at->toIso8601String(),
            'message' => $message,
        ];
    }

    /** @return array{ok: bool, finishedAt: string|null, message: string|null}|null */
    private static function lastRun(string $task): ?array
    {
        $run = SystemRuns::latest()[$task] ?? null;
        if ($run === null) {
            return null;
        }

        return ['ok' => (bool) $run->ok, 'finishedAt' => $run->finished_at === null ? null : (string) $run->finished_at, 'message' => $run->message];
    }

    /** @return array{state: string, lastConfirmedAt: string|null, daysAgo: int|null, stale: bool} */
    private static function externalCopy(): array
    {
        $copy = BackupHealth::externalCopy();

        return ['state' => $copy['state'], 'lastConfirmedAt' => $copy['last'], 'daysAgo' => $copy['days'], 'stale' => in_array($copy['state'], ['never', 'old'], true)];
    }

    /** @return array{freeBytes: int, totalBytes: int, freePercent: float, low: bool} */
    private static function disk(): array
    {
        $disk = BackupHealth::disk();

        return ['freeBytes' => $disk['free'], 'totalBytes' => $disk['total'], 'freePercent' => $disk['percent'], 'low' => $disk['low']];
    }

    /** @return list<array<string, mixed>> */
    private static function recoveries(): array
    {
        try {
            $all = RecoveryControl::all();
        } catch (Throwable) {
            return [];
        }

        return array_map(function (array $r) {
            $error = $r['error'] ?? null;

            return [
                'id' => $r['id'],
                'mode' => $r['mode'] ?? 'recovery',
                'status' => $r['status'] ?? 'attention',
                'statusLabel' => self::RECOVERY_STATUS[$r['status'] ?? 'attention'] ?? 'Perlu tindakan operator',
                'phase' => $r['phase'] ?? null,
                'steps' => array_map(fn ($s) => ['phase' => $s['phase'], 'label' => Recovery\RecoveryRunner::STEPS[$s['phase']] ?? $s['phase'], 'at' => $s['at']], $r['steps'] ?? []),
                'createdAt' => $r['created_at'] ?? null,
                'finishedAt' => $r['finished_at'] ?? null,
                'packageCreatedAt' => $r['package_created_at'] ?? null,
                'safetyPackage' => $r['safety_package'] ?? null,
                'error' => $error === null ? null : [
                    'code' => $error['code'] ?? 'RECOVERY_ATTENTION',
                    'message' => Copy::fill((string) __('actions.errors.'.($error['code'] ?? 'RECOVERY_ATTENTION')), (array) ($error['replace'] ?? [])),
                    'phase' => $error['phase'] ?? null,
                ],
                'warnings' => $r['warnings'] ?? [],
                'result' => $r['result'] ?? null,
                'previousDatabase' => in_array($r['status'] ?? '', ['awaiting_close', 'closed'], true) ? ($r['names']['pre_restore'] ?? null) : null,
            ];
        }, array_slice($all, 0, 20));
    }

    /** @return list<array<string, mixed>> */
    private static function uploads(?User $user): array
    {
        $out = [];
        foreach (Uploads::all() as $meta) {
            if ($user !== null && ($meta['user_id'] ?? null) !== $user->id) {
                continue;
            }
            $out[] = [
                'id' => (string) $meta['id'],
                'fileName' => $meta['file_name'],
                'size' => (int) $meta['size'],
                'chunkBytes' => (int) $meta['chunk_bytes'],
                'totalChunks' => (int) $meta['total_chunks'],
                'received' => $meta['received'] ?? [],
                'status' => $meta['status'],
                'summary' => $meta['summary'] ?? null,
                'clientUuid' => $meta['client_uuid'],
            ];
        }

        return $out;
    }
}
