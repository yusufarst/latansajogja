<?php

namespace App\Ops;

/**
 * The S15 binding of {@see PreMigrationBackup}: there is no backup module yet, so there is never a verified package.
 * `app:migrate` therefore refuses every migration of a populated production database until slice S20 binds the real one.
 */
final class NoPreMigrationBackup implements PreMigrationBackup
{
    public function verifiedWithin(string $release, int $minutes): bool
    {
        return false;
    }

    public function makeAndVerify(string $release): void
    {
        throw new BackupUnavailable('Modul cadangan belum tersedia (slice S20): tidak ada paket cadangan terverifikasi.');
    }
}
