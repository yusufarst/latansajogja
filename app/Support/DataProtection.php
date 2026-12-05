<?php

namespace App\Support;

use Illuminate\Console\Events\CommandStarting;
use Illuminate\Database\Console\Migrations\FreshCommand;
use Illuminate\Database\Console\Migrations\RefreshCommand;
use Illuminate\Database\Console\Migrations\ResetCommand;
use Illuminate\Database\Console\Migrations\RollbackCommand;
use Illuminate\Database\Console\Seeds\SeedCommand;
use Illuminate\Database\Console\WipeCommand;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Production Data Protection — Zero Destructive Access (docs/10-DATA-PROTECTION.md §3).
 *
 * A database is disposable only when APP_ENV is local or testing, DB_DISPOSABLE=true is set explicitly, and the
 * database carries no production mark (its comment holds `latansajogja:production`, set by the operator at setup).
 * APP_ENV alone is never trusted. Destructive console commands, seeding and plain `migrate` are refused on every
 * other database.
 */
final class DataProtection
{
    public const MARK = 'latansajogja:production';

    /** Console commands that wipe, reset, roll back or seed. */
    public const DESTRUCTIVE = ['migrate:fresh', 'migrate:refresh', 'migrate:reset', 'migrate:rollback', 'db:wipe', 'db:seed'];

    /** Laravel's own prohibitable commands, switched on for every non-disposable database. */
    public const PROHIBITABLE = [
        FreshCommand::class,
        RefreshCommand::class,
        ResetCommand::class,
        RollbackCommand::class,
        WipeCommand::class,
        SeedCommand::class,
    ];

    /** Set only by the restricted migration runner (`app:migrate`, docs/10 §4) around its own `migrate` call. */
    private static bool $migrationRunner = false;

    public static function disposable(): bool
    {
        if (! app()->environment(['local', 'testing']) || config('database.disposable') !== true) {
            return false;
        }

        return ! self::marked();
    }

    /** True when the connected database carries the production mark, or when that cannot be read. */
    public static function marked(): bool
    {
        try {
            $comment = DB::scalar("select shobj_description(oid, 'pg_database') from pg_database where datname = current_database()");
        } catch (Throwable) {
            return true;
        }

        return is_string($comment) && str_contains($comment, self::MARK);
    }

    /** Runs `$callback` as the authorized migration runner. */
    public static function asMigrationRunner(callable $callback): mixed
    {
        self::$migrationRunner = true;
        try {
            return $callback();
        } finally {
            self::$migrationRunner = false;
        }
    }

    /** Refuses a guarded command unless the database is disposable (or `migrate` comes from the runner). */
    public static function guard(CommandStarting $event): void
    {
        $command = (string) $event->command;
        $guarded = in_array($command, self::DESTRUCTIVE, true) || ($command === 'migrate' && ! self::$migrationRunner);
        if ($guarded && ! self::disposable()) {
            throw new RuntimeException("Perintah {$command} ditolak: database ini tidak ditandai sekali-pakai (docs/10-DATA-PROTECTION.md §3).");
        }
    }

    /** Refuses synthetic data anywhere but a disposable database. */
    public static function assertSyntheticAllowed(): void
    {
        if (app()->isProduction() || ! self::disposable()) {
            throw new RuntimeException('DemoSeeder menolak berjalan: hanya untuk database sekali-pakai (docs/10-DATA-PROTECTION.md §3).');
        }
    }
}
