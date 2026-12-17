<?php

namespace App\Backup;

use App\Models\BackupPackage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use JsonException;
use RuntimeException;
use Throwable;

/**
 * The packages on the backups volume and their rows. The volume is the source of truth: each verified package has a
 * sidecar `{file}.json` written, atomically, only after the read-back check passed, and rewritten when copy or off-site
 * metadata changes, and {@see self::sync()} rebuilds or upgrades the rows from the sidecars after the database was
 * replaced by a restore. A file without a sidecar is not a verified package and is never listed, restored from or counted.
 */
final class BackupCatalog
{
    /** @var array<string, int> */
    private const COPY_RANK = ['none' => 0, 'written' => 1, 'matched' => 2, 'confirmed' => 3];

    public static function sidecarPath(string $fileName): string
    {
        return Volume::packagePath($fileName).'.json';
    }

    /** Writes the sidecar (mode 0600) by temp file and rename. */
    public static function writeSidecar(BackupPackage $package): void
    {
        $data = [
            'file_name' => $package->file_name,
            'kind' => $package->kind,
            'size_bytes' => $package->size_bytes,
            'sha256' => $package->sha256,
            'recipient_fingerprint' => $package->recipient_fingerprint,
            'release' => $package->release,
            'image_digest' => $package->image_digest,
            'last_migration' => $package->last_migration,
            'postgres_version' => $package->postgres_version,
            'summary' => $package->summary,
            'created_at' => $package->created_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            'verified_at' => $package->verified_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            'copy_state' => $package->copy_state ?: 'none',
            'copy_method' => $package->copy_method,
            'copy_written_at' => $package->copy_written_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            'copy_matched_at' => $package->copy_matched_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            'copy_confirmed_at' => $package->copy_confirmed_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            'offsite_at' => $package->offsite_at?->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
        $path = self::sidecarPath($package->file_name);
        $temporary = $path.'.'.bin2hex(random_bytes(4)).'.tmp';
        Volume::secretFile($temporary);
        if (file_put_contents($temporary, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) === false) {
            @unlink($temporary);
            throw new RuntimeException('The package sidecar cannot be written.');
        }
        rename($temporary, $path);
    }

    /**
     * Brings the rows in line with the volume: a verified package with a sidecar and no row gets its row back (including
     * its external-copy and off-site metadata), an existing row adopts higher copy/off-site metadata without ever
     * downgrading, and a verified row whose file is gone is marked removed. Safe to call at any time.
     */
    public static function sync(): void
    {
        if (! Schema::hasTable('backup_packages')) {
            return;
        }
        Volume::ensure();
        $names = [];
        foreach (glob(Volume::packages().'/latansajogja-*'.Volume::EXTENSION.'.json') ?: [] as $sidecar) {
            $name = basename($sidecar, '.json');
            if (! Volume::isPackageName($name) || ! is_file(Volume::packagePath($name))) {
                continue;
            }
            $names[$name] = true;
            try {
                $data = json_decode((string) file_get_contents($sidecar), true, 8, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                continue;
            }
            if (! is_array($data) || ! Manifest::validHash($data['sha256'] ?? null) || ! is_int($data['size_bytes'] ?? null)
                || ! in_array($data['kind'] ?? null, BackupPackage::KINDS, true) || ! is_string($data['recipient_fingerprint'] ?? null)) {
                continue;
            }
            $copyState = is_string($data['copy_state'] ?? null) && isset(self::COPY_RANK[$data['copy_state']])
                ? $data['copy_state']
                : 'none';
            $copyMethod = in_array($data['copy_method'] ?? null, ['stream', 'file'], true)
                ? $data['copy_method']
                : null;
            $copyWrittenAt = self::parseTimestamp($data['copy_written_at'] ?? null);
            $copyMatchedAt = self::parseTimestamp($data['copy_matched_at'] ?? null);
            $copyConfirmedAt = self::parseTimestamp($data['copy_confirmed_at'] ?? null);
            $offsiteAt = self::parseTimestamp($data['offsite_at'] ?? null);

            $existing = BackupPackage::query()->where('file_name', $name)->first();
            if ($existing !== null) {
                $updates = [];
                if ($existing->removed_at !== null) {
                    $updates['removed_at'] = null;
                }
                $currentRank = self::COPY_RANK[$existing->copy_state ?? 'none'] ?? 0;
                $sidecarRank = self::COPY_RANK[$copyState];
                if ($sidecarRank > $currentRank) {
                    $updates['copy_state'] = $copyState;
                    $updates['copy_method'] = $existing->copy_method ?? $copyMethod;
                    $updates['copy_written_at'] = $existing->copy_written_at ?? $copyWrittenAt;
                    $updates['copy_matched_at'] = $existing->copy_matched_at ?? $copyMatchedAt;
                    $updates['copy_confirmed_at'] = $existing->copy_confirmed_at ?? $copyConfirmedAt;
                } else {
                    if ($existing->copy_method === null && $copyMethod !== null && $currentRank > 0) {
                        $updates['copy_method'] = $copyMethod;
                    }
                    if ($existing->copy_written_at === null && $copyWrittenAt !== null && $currentRank >= 1) {
                        $updates['copy_written_at'] = $copyWrittenAt;
                    }
                    if ($existing->copy_matched_at === null && $copyMatchedAt !== null && $currentRank >= 2) {
                        $updates['copy_matched_at'] = $copyMatchedAt;
                    }
                    if ($existing->copy_confirmed_at === null && $copyConfirmedAt !== null && $currentRank >= 3) {
                        $updates['copy_confirmed_at'] = $copyConfirmedAt;
                    }
                }
                if ($existing->offsite_at === null && $offsiteAt !== null) {
                    $updates['offsite_at'] = $offsiteAt;
                }
                if ($updates !== []) {
                    $existing->forceFill($updates)->save();
                }

                continue;
            }

            $row = new BackupPackage;
            $row->forceFill([
                'kind' => $data['kind'],
                'state' => 'verified',
                'file_name' => $name,
                'size_bytes' => $data['size_bytes'],
                'sha256' => $data['sha256'],
                'recipient_fingerprint' => $data['recipient_fingerprint'],
                'release' => $data['release'] ?? null,
                'image_digest' => $data['image_digest'] ?? null,
                'last_migration' => $data['last_migration'] ?? null,
                'postgres_version' => $data['postgres_version'] ?? null,
                'summary' => $data['summary'] ?? null,
                'created_at' => self::parseTimestamp($data['created_at'] ?? null) ?? CarbonImmutable::now(),
                'verified_at' => self::parseTimestamp($data['verified_at'] ?? null) ?? CarbonImmutable::now(),
                'copy_state' => $copyState,
                'copy_method' => $copyMethod,
                'copy_written_at' => $copyWrittenAt,
                'copy_matched_at' => $copyMatchedAt,
                'copy_confirmed_at' => $copyConfirmedAt,
                'offsite_at' => $offsiteAt,
            ])->save();
        }
        BackupPackage::query()->where('state', 'verified')->whereNull('removed_at')->get()
            ->reject(fn (BackupPackage $p) => isset($names[$p->file_name]))
            ->each(fn (BackupPackage $p) => $p->forceFill(['removed_at' => now()])->save());
    }

    private static function parseTimestamp(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }
        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }

    /** Verified, still present packages, newest first. @return Collection<int, BackupPackage> */
    public static function present(): Collection
    {
        if (! Schema::hasTable('backup_packages')) {
            return new Collection;
        }

        return BackupPackage::query()->where('state', 'verified')->whereNull('removed_at')->orderByDesc('created_at')->orderByDesc('id')->get();
    }

    public static function newest(): ?BackupPackage
    {
        return self::present()->first();
    }

    /** A package row whose file exists with the recorded size (cheap check; the hash is read back at verification). */
    public static function fileMatches(BackupPackage $package): bool
    {
        $path = Volume::packagePath($package->file_name);

        return is_file($path) && (int) filesize($path) === (int) $package->size_bytes;
    }
}
