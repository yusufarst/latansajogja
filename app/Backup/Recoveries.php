<?php

namespace App\Backup;

use App\Backup\Recovery\RecoveryControl;

/** What the backups volume says about recoveries and maintenance (docs/10 §9): readable when the database is not. */
final class Recoveries
{
    /** @return list<array<string, mixed>> recoveries that are still open */
    public static function open(): array
    {
        return array_values(array_filter(RecoveryControl::all(), fn (array $r) => in_array($r['status'] ?? 'attention', RecoveryControl::OPEN, true)));
    }

    /** File names of the packages an open recovery still needs: its *Sebelum pemulihan* package. @return list<string> */
    public static function protectedPackageNames(): array
    {
        return array_values(array_filter(array_map(fn (array $r) => $r['safety_package'] ?? null, self::open())));
    }

    /**
     * Free space a recovery needs on the backups and files volume (docs/10 §9 step 3): the extracted package, the isolated copy
     * and the safety package, three times the live database plus the package, plus the free-space reserve.
     */
    public static function needed(int $liveDatabaseBytes, int $packageBytes): int
    {
        return (int) ceil(3 * ($liveDatabaseBytes + $packageBytes) * (1 + (float) config('ops.backups.keep_free_percent') / 100));
    }

    public static function maintenancePath(): string
    {
        return Volume::recovery().'/maintenance.json';
    }

    /** The maintenance record while a recovery has the application closed, else null. @return array<string, mixed>|null */
    public static function maintenance(): ?array
    {
        $path = self::maintenancePath();
        if (! is_file($path)) {
            return null;
        }
        $data = json_decode((string) @file_get_contents($path), true);

        // An unreadable record still means closed: the recovery that wrote it decides when it is lifted.
        return is_array($data) ? $data : ['recovery' => null, 'since' => null];
    }

    /** Closes the application for everyone but the owner's S-76 (docs/10 §9 step 6). Written atomically; the scheduler checks it too. */
    public static function enterMaintenance(string $recoveryId): void
    {
        Volume::directory(Volume::recovery());
        $path = self::maintenancePath();
        $temporary = $path.'.'.getmypid().'.tmp';
        file_put_contents($temporary, json_encode(['recovery' => $recoveryId, 'since' => gmdate('c')], JSON_THROW_ON_ERROR));
        chmod($temporary, 0600);
        rename($temporary, $path);
    }

    public static function leaveMaintenance(): void
    {
        @unlink(self::maintenancePath());
    }
}
