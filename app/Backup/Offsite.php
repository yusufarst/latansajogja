<?php

namespace App\Backup;

use App\Models\BackupPackage;
use App\Ops\SystemRuns;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

/**
 * The optional off-site copy (docs/10 §8.2, T-OPS-03): the newest verified package, already encrypted, is copied with
 * rclone to the remote of `BACKUP_OFFSITE_REMOTE` (the zero-cost S3-compatible bucket of Q-11), its size is read back, and
 * remote files that are no longer local packages are removed, so remote retention mirrors the local one. Without a remote
 * nothing is ever uploaded. rclone sees only its own `RCLONE_*` variables, never database or application secrets.
 */
final class Offsite
{
    public static function remote(): ?string
    {
        $remote = config('ops.offsite.remote');

        return is_string($remote) && $remote !== '' ? rtrim($remote, '/') : null;
    }

    public static function configured(): bool
    {
        return self::remote() !== null;
    }

    /** Copies the package and checks its size at the remote. @throws RuntimeException */
    public static function upload(BackupPackage $package): void
    {
        $remote = self::remote() ?? throw new RuntimeException('No off-site remote is configured.');
        $source = Volume::packagePath($package->file_name);
        if (! BackupCatalog::fileMatches($package)) {
            throw new RuntimeException('The package file is missing or has another size than recorded.');
        }
        Faults::check('offsite.upload');
        $copy = Proc::run([self::bin(), 'copyto', '--config=/dev/null', '--retries=3', '--low-level-retries=3', $source, $remote.'/'.$package->file_name], [
            'env' => self::environment(),
            'timeout' => (int) config('ops.backups.step_seconds.restore_db'),
        ]);
        if (! $copy->ok()) {
            throw new RuntimeException('rclone could not copy the package: '.($copy->timedOut ? 'time limit' : Redact::message($copy->stderr)));
        }
        $size = self::remoteSizes($remote)[$package->file_name] ?? null;
        if ($size !== (int) $package->size_bytes) {
            throw new RuntimeException('The copy at the remote has another size than the package.');
        }
    }

    /**
     * Uploads the newest verified package when it is not off-site yet, records the run in `system_runs`
     * (`offsite_copy`) and mirrors retention. Never throws: a failed copy is recorded and shown in *Perlu perhatian*.
     */
    public static function run(): void
    {
        if (! self::configured() || ! Schema::hasTable('backup_packages')) {
            return;
        }
        $package = BackupCatalog::newest();
        if ($package === null || $package->offsite_at !== null) {
            return;
        }
        $run = SystemRuns::start(SystemRuns::OFFSITE_COPY);
        try {
            self::upload($package);
            $package->forceFill(['offsite_at' => now()])->save();
            BackupCatalog::writeSidecar($package);
            self::mirror();
            SystemRuns::finish($run, true, $package->file_name);
        } catch (Throwable $e) {
            SystemRuns::finish($run, false, Redact::message(SystemRuns::failure($e)));
        }
    }

    /** Removes remote package files that are no longer local packages. Never empties the remote. */
    public static function mirror(): void
    {
        $remote = self::remote();
        if ($remote === null) {
            return;
        }
        $local = BackupCatalog::present()->pluck('file_name')->flip();
        if ($local->isEmpty()) {
            return;
        }
        $names = array_keys(self::remoteSizes($remote));
        sort($names);
        $newest = end($names) ?: null;
        foreach ($names as $name) {
            if ($name === $newest || $local->has($name) || ! Volume::isPackageName($name)) {
                continue;
            }
            Proc::run([self::bin(), 'deletefile', '--config=/dev/null', $remote.'/'.$name], ['env' => self::environment(), 'timeout' => 300]);
        }
    }

    /** @return array<string, int> remote package file name => size */
    public static function remoteSizes(string $remote): array
    {
        $listing = Proc::run([self::bin(), 'lsjson', '--config=/dev/null', '--files-only', $remote], ['env' => self::environment(), 'capture' => true, 'timeout' => 300]);
        if (! $listing->ok()) {
            throw new RuntimeException('rclone could not list the remote: '.Redact::message($listing->stderr));
        }
        $items = json_decode($listing->stdout, true) ?: [];
        $sizes = [];
        foreach ($items as $item) {
            if (isset($item['Name'], $item['Size']) && is_string($item['Name']) && Volume::isPackageName($item['Name'])) {
                $sizes[$item['Name']] = (int) $item['Size'];
            }
        }

        return $sizes;
    }

    private static function bin(): string
    {
        return (string) config('ops.bin.rclone');
    }

    /** @return array<string, string> only the RCLONE_* variables */
    private static function environment(): array
    {
        $env = [];
        foreach (getenv() as $name => $value) {
            if (is_string($value) && str_starts_with((string) $name, 'RCLONE_')) {
                $env[(string) $name] = $value;
            }
        }

        return $env;
    }
}
