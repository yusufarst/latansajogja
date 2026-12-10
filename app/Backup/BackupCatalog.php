<?php

namespace App\Backup;

use App\Models\BackupPackage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use JsonException;
use RuntimeException;

/**
 * The packages on the backups volume and their rows. The volume is the source of truth: each verified package has a
 * sidecar `{file}.json` written, atomically, only after the read-back check passed, and {@see self::sync()} rebuilds
 * the rows from the sidecars after the database was replaced by a restore. A file without a sidecar is not a verified
 * package and is never listed, restored from or counted.
 */
final class BackupCatalog
{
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
     * Brings the rows in line with the volume: a verified package with a sidecar and no row gets its row back (copy
     * state starts at none); a verified row whose file is gone is marked removed. Safe to call at any time.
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
            if (BackupPackage::query()->where('file_name', $name)->exists()) {
                BackupPackage::query()->where('file_name', $name)->whereNotNull('removed_at')->update(['removed_at' => null]);

                continue;
            }
            try {
                $data = json_decode((string) file_get_contents($sidecar), true, 8, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                continue;
            }
            if (! is_array($data) || ! Manifest::validHash($data['sha256'] ?? null) || ! is_int($data['size_bytes'] ?? null)
                || ! in_array($data['kind'] ?? null, BackupPackage::KINDS, true) || ! is_string($data['recipient_fingerprint'] ?? null)) {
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
                'created_at' => CarbonImmutable::parse($data['created_at'] ?? 'now'),
                'verified_at' => CarbonImmutable::parse($data['verified_at'] ?? 'now'),
            ])->save();
        }
        BackupPackage::query()->where('state', 'verified')->whereNull('removed_at')->get()
            ->reject(fn (BackupPackage $p) => isset($names[$p->file_name]))
            ->each(fn (BackupPackage $p) => $p->forceFill(['removed_at' => now()])->save());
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
