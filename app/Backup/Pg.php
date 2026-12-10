<?php

namespace App\Backup;

use RuntimeException;

/** The PostgreSQL client programs (docs/10 §8, §9): dump, list and restore, always through stdin, stdout and files. */
final class Pg
{
    /** Tables whose rows are never part of a package: sessions end with a restore, the cache is rebuilt (docs/10 §8). */
    public const EXCLUDED_DATA = ['sessions', 'cache', 'cache_locks'];

    public static function dumpBin(): string
    {
        return (string) config('ops.bin.pg_dump');
    }

    public static function restoreBin(): string
    {
        return (string) config('ops.bin.pg_restore');
    }

    /** `pg_dump --version` output, e.g. `pg_dump (PostgreSQL) 18.7`. */
    public static function dumpVersion(): string
    {
        $result = Proc::run([self::dumpBin(), '--version'], ['capture' => true, 'timeout' => 30]);

        return $result->ok() ? trim($result->stdout) : 'unknown';
    }

    /** One consistent snapshot as a custom-format dump written to `$out` (mode 0600). */
    public static function dump(string $snapshot, string $out, int $timeout): void
    {
        $argv = [self::dumpBin(), '--format=custom', '--no-sync', '--snapshot='.$snapshot];
        foreach (self::EXCLUDED_DATA as $table) {
            $argv[] = '--exclude-table-data='.$table;
        }
        $result = Proc::run($argv, ['env' => Database::environment('backup'), 'stdout_file' => $out, 'timeout' => $timeout]);
        if (! $result->ok() || ! is_file($out) || filesize($out) === 0) {
            throw new RuntimeException('pg_dump failed: '.($result->timedOut ? 'time limit' : mb_substr($result->stderr, 0, 300)));
        }
    }

    /** `pg_restore --list` over the dump: exit 0 and a non-empty table of contents. */
    public static function list(string $dump, int $timeout = 600): int
    {
        $result = Proc::run([self::restoreBin(), '--list'], ['stdin_file' => $dump, 'capture' => true, 'timeout' => $timeout]);
        $entries = count(array_filter(explode("\n", $result->stdout), fn (string $line) => $line !== '' && $line[0] !== ';'));
        if (! $result->ok() || $entries === 0) {
            throw new RuntimeException('pg_restore --list failed: '.mb_substr($result->stderr, 0, 300));
        }

        return $entries;
    }

    /** Restores the dump into the existing empty database `$database` as the recovery login. */
    public static function restore(string $dump, string $database, ?string $role, int $timeout): void
    {
        $argv = [self::restoreBin(), '--no-owner', '--no-acl', '--exit-on-error', '--dbname='.$database];
        if ($role !== null && $role !== '') {
            $argv[] = '--role='.$role;
        }
        $result = Proc::run($argv, ['env' => Database::environment('recovery', $database), 'stdin_file' => $dump, 'timeout' => $timeout]);
        if (! $result->ok()) {
            throw new RuntimeException('pg_restore failed: '.($result->timedOut ? 'time limit' : mb_substr($result->stderr, 0, 300)));
        }
    }
}
