<?php

namespace App\Ops;

/**
 * The package taken before a production migration (docs/10 §4, §8.2). The backup module itself is slice S20, which binds
 * its implementation over {@see NoPreMigrationBackup}; `app:migrate` asks this interface and nothing else, so it
 * refuses a production migration while no verified package exists.
 */
interface PreMigrationBackup
{
    /** Whether a verified *Sebelum migrasi* package of `$release` exists that is at most `$minutes` minutes old. */
    public function verifiedWithin(string $release, int $minutes): bool;

    /**
     * Makes a *Sebelum migrasi* package of `$release` and verifies it (readable, hashes match) before returning.
     *
     * @throws BackupUnavailable when no verified package could be made
     */
    public function makeAndVerify(string $release): void;
}
