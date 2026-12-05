<?php

namespace App\Domain\Numbering;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * The file `numbering/last-issued` on the file volume: the highest document sequence ever issued (docs/02 §6.6).
 * It is raised after each finalize commit under an exclusive file lock and never lowered; it outlives a database
 * restore because the volume is backed up apart from the database.
 */
final class NumberingGuard
{
    public const PATH = 'numbering/last-issued';

    /** The guard value; a missing file is recreated from the register. */
    public static function read(): int
    {
        $disk = Storage::disk('local');
        if (! $disk->exists(self::PATH)) {
            $value = self::registered();
            self::raise($value);

            return $value;
        }

        return (int) trim((string) $disk->get(self::PATH));
    }

    /** Raises the guard to at least `$sequence`; never lowers it. */
    public static function raise(int $sequence): void
    {
        $disk = Storage::disk('local');
        $disk->makeDirectory(dirname(self::PATH));
        $handle = fopen($disk->path(self::PATH), 'c+');
        if ($handle === false) {
            throw new RuntimeException('The numbering guard cannot be opened.');
        }
        try {
            flock($handle, LOCK_EX);
            $current = (int) trim((string) stream_get_contents($handle));
            if ($sequence > $current) {
                ftruncate($handle, 0);
                rewind($handle);
                fwrite($handle, (string) $sequence);
                fflush($handle);
            }
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /** The register's highest covered sequence: issued entries and reconciled ranges (BR-42). */
    public static function registered(): int
    {
        $row = DB::selectOne(
            "select greatest(
                coalesce((select max(sequence) from document_issues where event = 'issued'), 0),
                coalesce((select max(to_sequence) from document_issues where event = 'reconciled'), 0)
            ) as value",
        );

        return (int) $row->value;
    }

    /**
     * Throws NUMBERING_LOCKED while the guard is above the register. The guard is read first and the register
     * second, so a commit in between cannot raise a false alarm (§6.6).
     */
    public static function check(): void
    {
        $guard = self::read();
        $registered = self::registered();
        if ($guard > $registered) {
            throw new NumberingLocked($guard, $registered);
        }
    }

    public static function isLocked(): bool
    {
        return self::read() > self::registered();
    }
}
