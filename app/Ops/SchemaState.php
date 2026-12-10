<?php

namespace App\Ops;

use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\DB;

/**
 * Which migrations of this image the database has not run (docs/10 §3 guard 3, T-DP-03). `/up` answers 503
 * `SCHEMA_BEHIND` while any is pending, so an image deployed before its approved migration never becomes healthy and
 * the old container keeps serving. Nothing here changes the database.
 */
final class SchemaState
{
    /**
     * Names of the migration files with no row in `migrations`, oldest first. Every file counts as pending when the
     * `migrations` table does not exist yet (a database that was never migrated).
     *
     * @return list<string>
     */
    public static function pending(): array
    {
        /** @var Migrator $migrator */
        $migrator = app('migrator');
        $files = array_keys($migrator->getMigrationFiles([...$migrator->paths(), database_path('migrations')]));
        $ran = $migrator->repositoryExists() ? $migrator->getRepository()->getRan() : [];

        return array_values(array_diff($files, $ran));
    }

    /** True when the database holds no application tables, only (maybe) the `migrations` table: nothing to lose. */
    public static function databaseIsEmpty(): bool
    {
        $tables = DB::select("select tablename from pg_tables where schemaname = current_schema() and tablename <> 'migrations'");

        return $tables === [];
    }
}
