<?php

namespace App\Backup;

use App\Support\DataProtection;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The connections of the backup and recovery jobs (docs/10 §2): `backup` reads, `recovery` creates, renames and, for its
 * own scratch database only, drops databases. On a disposable database (local development and tests) the runtime login
 * stands in when no separate login is configured; on any other database a missing login is a refusal, never a fallback.
 */
final class Database
{
    /**
     * Set by the recovery for the window in which the live database name is swapped: the database cannot be asked whether it
     * is disposable while it is renamed away, so a fallback that was accepted before the window stays in force for its length.
     */
    private static bool $pinned = false;

    public static function pin(bool $on): void
    {
        self::$pinned = $on;
    }

    /** @return array<string, mixed> */
    public static function config(string $name): array
    {
        $config = (array) config("database.connections.{$name}");
        if ((string) ($config['username'] ?? '') !== '' && ! ($config['_fallback'] ?? false)) {
            return $config;
        }
        if (self::$pinned && ($config['_fallback'] ?? false) === true) {
            return $config;
        }
        if (! DataProtection::disposable()) {
            throw new RuntimeException("The {$name} login (DB_".strtoupper($name).'_*) is not configured.');
        }
        // A disposable database has no separate logins: the runtime login stands in. It follows the default connection every
        // time, because a test or a rehearsal may point that at another database.
        $default = (array) config('database.connections.'.config('database.default'));
        $fallback = $name === 'recovery'
            ? [...$default, 'database' => (string) env('DB_RECOVERY_DATABASE', 'postgres'), '_fallback' => true]
            : [...$default, '_fallback' => true];
        if ($config !== $fallback) {
            config(["database.connections.{$name}" => $fallback]);
            DB::purge($name);
        }

        return $fallback;
    }

    public static function connection(string $name): Connection
    {
        self::config($name);

        return DB::connection($name);
    }

    /** The libpq variables for a child process: host, port, login and database, never a command-line password. */
    public static function environment(string $name, ?string $database = null): array
    {
        $config = self::config($name);

        return [
            'PGHOST' => (string) ($config['host'] ?? '127.0.0.1'),
            'PGPORT' => (string) ($config['port'] ?? '5432'),
            'PGUSER' => (string) $config['username'],
            'PGPASSWORD' => (string) ($config['password'] ?? ''),
            'PGDATABASE' => $database ?? (string) $config['database'],
            'PGSSLMODE' => (string) ($config['sslmode'] ?? 'prefer'),
            'PGCONNECT_TIMEOUT' => '15',
        ];
    }
}
