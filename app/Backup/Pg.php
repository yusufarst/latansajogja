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

    /**
     * The table-of-contents entry kinds a package may hold (docs/10 §8): exactly what the migrations and
     * `database/sql/roles.sql` create. Anything else (rules, policies, event triggers, publications, subscriptions, foreign
     * servers, large objects, procedures, types, other schemas or extensions) refuses the whole package.
     */
    public const TOC_KINDS = [
        'ACL', 'COMMENT', 'CONSTRAINT', 'DEFAULT', 'DEFAULT ACL', 'EXTENSION', 'FK CONSTRAINT', 'FUNCTION', 'INDEX', 'SCHEMA',
        'SEQUENCE', 'SEQUENCE OWNED BY', 'SEQUENCE SET', 'TABLE', 'TABLE DATA', 'TRIGGER', 'VIEW',
    ];

    /** The only extensions a package may create (the trigram index of the search, BR-02). */
    public const EXTENSIONS = ['pg_trgm'];

    /** Kinds never restored: the grants of docs/10 §2 are given by the recovery itself, never taken from a package. */
    private const TOC_SKIPPED = ['ACL', 'DEFAULT ACL'];

    /** Kinds that may name no schema (`-`): the extension, the `public` schema and their comments and grants. */
    private const TOC_GLOBAL = ['ACL', 'COMMENT', 'EXTENSION', 'SCHEMA'];

    /**
     * `pg_restore --list` over the dump: exit 0, a non-empty table of contents and only the allowed entries
     * ({@see restoreList()}). A build stops here, so a package that a recovery would refuse is never made.
     */
    public static function list(string $dump, int $timeout = 600): int
    {
        try {
            return count(self::restoreList(self::listing($dump, $timeout)));
        } catch (Refusal $e) {
            throw new RuntimeException('pg_restore --list: '.$e->getMessage());
        }
    }

    /**
     * The entries of a `pg_restore --list` table of contents that a restore runs, in their order; the grant entries are
     * left out. A line that is not an entry of an allowed kind in the `public` schema refuses the whole package.
     *
     * @return list<string>
     *
     * @throws Refusal PACKAGE_UNSAFE
     */
    public static function restoreList(string $listing): array
    {
        $kinds = self::TOC_KINDS;
        usort($kinds, fn (string $a, string $b) => strlen($b) <=> strlen($a));
        $keep = [];
        foreach (preg_split('/\r?\n/', $listing) ?: [] as $line) {
            if ($line === '' || $line[0] === ';') {
                continue;
            }
            if (preg_match('/^\d+; \d+ \d+ (.+)$/', $line, $m) !== 1) {
                throw new Refusal('PACKAGE_UNSAFE', [], 'The dump lists an entry that cannot be read: '.mb_substr($line, 0, 120));
            }
            $kind = null;
            foreach ($kinds as $candidate) {
                if (str_starts_with($m[1], $candidate.' ')) {
                    $kind = $candidate;
                    break;
                }
            }
            $rest = $kind === null ? '' : substr($m[1], strlen($kind) + 1);
            $space = strpos($rest, ' ');
            $schema = $space === false ? '' : substr($rest, 0, $space);
            $nameOwner = $space === false ? '' : substr($rest, $space + 1);
            $last = strrpos($nameOwner, ' ');
            $name = $last === false ? '' : substr($nameOwner, 0, $last);
            if ($kind === null || $name === '' || ! self::allowedEntry($kind, $schema, $name)) {
                throw new Refusal('PACKAGE_UNSAFE', [], 'The dump holds an entry this application never creates: '.mb_substr($m[1], 0, 120));
            }
            if (! in_array($kind, self::TOC_SKIPPED, true)) {
                $keep[] = $line;
            }
        }
        if ($keep === []) {
            throw new Refusal('PACKAGE_INVALID', [], 'The dump lists no entry to restore.');
        }

        return $keep;
    }

    private static function allowedEntry(string $kind, string $schema, string $name): bool
    {
        if ($schema === '-') {
            $targets = ['SCHEMA public', ...array_map(fn (string $e) => 'EXTENSION '.$e, self::EXTENSIONS)];

            return in_array($kind, self::TOC_GLOBAL, true) && match ($kind) {
                'EXTENSION' => in_array($name, self::EXTENSIONS, true),
                'SCHEMA' => $name === 'public',
                default => in_array($name, $targets, true),
            };
        }

        return $schema === 'public' && ! in_array($kind, ['EXTENSION', 'SCHEMA'], true);
    }

    /**
     * Reading a package (docs/10 §8 step 5): the dump must list, and list only allowed entries; returns the entries a restore
     * would run.
     *
     * @throws Refusal PACKAGE_CORRUPT when `pg_restore` cannot read the dump, PACKAGE_UNSAFE for an entry not allowed
     */
    public static function checkDump(string $dump, int $timeout): int
    {
        try {
            $listing = self::listing($dump, $timeout);
        } catch (RuntimeException $e) {
            throw new Refusal('PACKAGE_CORRUPT', [], $e->getMessage());
        }

        return count(self::restoreList($listing));
    }

    /** The raw `pg_restore --list` output of the dump. */
    private static function listing(string $dump, int $timeout): string
    {
        $result = Proc::run([self::restoreBin(), '--list'], ['stdin_file' => $dump, 'capture' => true, 'timeout' => $timeout]);
        if (! $result->ok()) {
            throw new RuntimeException('pg_restore --list failed: '.($result->timedOut ? 'time limit' : mb_substr($result->stderr, 0, 300)));
        }

        return $result->stdout;
    }

    /**
     * Checks the dump's table of contents ({@see restoreList()}) and writes the list a restore runs to `$listFile` (0600).
     *
     * @throws Refusal PACKAGE_UNSAFE
     */
    public static function writeRestoreList(string $dump, string $listFile, int $timeout = 600): void
    {
        $lines = self::restoreList(self::listing($dump, $timeout));
        // A list left by an interrupted attempt is replaced, never reused.
        @unlink($listFile);
        Volume::secretFile($listFile);
        if (file_put_contents($listFile, implode("\n", $lines)."\n") === false) {
            throw new RuntimeException('The restore list cannot be written.');
        }
    }

    /**
     * Restores the dump into the existing empty database `$database` as the recovery login, running only the entries the
     * table of contents allows ({@see restoreList()}, `--use-list`), checked again here on the very file that is restored.
     */
    public static function restore(string $dump, string $database, ?string $role, int $timeout): void
    {
        $listFile = $dump.'.list';
        self::writeRestoreList($dump, $listFile);
        $argv = [self::restoreBin(), '--no-owner', '--no-acl', '--exit-on-error', '--use-list='.$listFile, '--dbname='.$database];
        if ($role !== null && $role !== '') {
            $argv[] = '--role='.$role;
        }
        try {
            $result = Proc::run($argv, ['env' => Database::environment('recovery', $database), 'stdin_file' => $dump, 'timeout' => $timeout]);
        } finally {
            @unlink($listFile);
        }
        if (! $result->ok()) {
            throw new RuntimeException('pg_restore failed: '.($result->timedOut ? 'time limit' : mb_substr($result->stderr, 0, 300)));
        }
    }
}
