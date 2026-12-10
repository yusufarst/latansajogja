<?php

namespace App\Console\Commands;

use App\Ops\BackupUnavailable;
use App\Ops\Integrity as IntegrityChecks;
use App\Ops\OperationsBusy;
use App\Ops\OperationsLease;
use App\Ops\OperationsLock;
use App\Ops\PreMigrationBackup;
use App\Ops\SchemaState;
use App\Ops\SystemRuns;
use App\Support\Activity;
use App\Support\DataProtection;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * `app:migrate --release=<sha>`: the only way a production schema changes (docs/10-DATA-PROTECTION.md §4, T-DP-03).
 *
 * It refuses unless all of these hold, checked in this order and before the database is touched:
 *  1. it runs in the ops container (`OPS_CONTAINER=true`, set only on that resource);
 *  2. `--release` equals the image's `APP_VERSION`;
 *  3. the operations lock is free and is taken for the whole run (docs/10 §10);
 *  4. a verified pre-migration package of this release, at most 60 minutes old, exists, or one is made and verified now.
 *     Waived only when there is nothing to lose: a disposable database (`DataProtection::disposable()`, which a production
 *     mark always defeats) or a database with no tables at all (the very first schema);
 *  5. the migration login is configured (`DB_MIGRATOR_*`) and is not the runtime login.
 *
 * It then migrates as `latansajogja_migrator` with Laravel's {@see Migrator} service on the `migrator` connection, runs
 * `app:integrity`'s checks and records the outcome in `system_runs` and the activity log.
 *
 * It never calls the `migrate` console command and never opens, flags or relaxes the {@see DataProtection} guard (it only
 * asks `DataProtection::disposable()`): plain `php artisan migrate` stays refused on a protected database exactly as T-DP-01
 * tests, also while this command runs.
 */
#[Signature('app:migrate {--release= : The commit SHA of this image (must equal APP_VERSION)}')]
#[Description('Run the pending migrations as the migration login after the ops container, release, lock and backup checks')]
class Migrate extends Command
{
    private const CONNECTION = 'migrator';

    public function handle(OperationsLock $lock, PreMigrationBackup $backup): int
    {
        /** @var Migrator $migrator */
        $migrator = app('migrator');
        $release = trim((string) $this->option('release'));

        if (config('ops.container') !== true) {
            return $this->refuse('Refused: app:migrate runs only in the ops container (OPS_CONTAINER=true).');
        }
        $version = (string) config('app.version');
        if ($release === '' || $version === '' || ! hash_equals($version, $release)) {
            return $this->refuse('Refused: --release must equal the APP_VERSION of this image.');
        }

        try {
            $pending = SchemaState::pending();
        } catch (Throwable $e) {
            return $this->refuse('The database cannot be read: '.class_basename($e).'.');
        }
        if ($pending === []) {
            $this->info('Nothing to migrate.');

            return self::SUCCESS;
        }

        try {
            $lease = $lock->acquire('migrate', ['release' => $release, 'payload' => ['pending' => count($pending)]]);
        } catch (OperationsBusy $e) {
            return $this->refuse('Refused: '.$e->getMessage());
        }

        $ok = false;
        $message = null;
        $runId = null;
        try {
            $runId = SystemRuns::start(SystemRuns::MIGRATE);
            [$ok, $message] = $this->migrate($backup, $migrator, $release, $pending, $lease);
        } catch (Throwable $e) {
            $message = SystemRuns::failure($e);
            $this->error('Migration failed: '.$message.' Fix forward with a new migration; never roll back.');
        } finally {
            // The tables of this very release may have just been created: record the run now.
            $runId ??= SystemRuns::start(SystemRuns::MIGRATE);
            SystemRuns::finish($runId, $ok, $message);
            $lease->release($ok, $message);
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @param  list<string>  $pending
     * @return array{0: bool, 1: string}
     */
    private function migrate(PreMigrationBackup $backup, Migrator $migrator, string $release, array $pending, OperationsLease $lease): array
    {
        $minutes = (int) config('ops.migration_backup_minutes');
        $disposable = DataProtection::disposable();
        if ($disposable) {
            $this->warn('Disposable database: the backup check is skipped.');
        } elseif (SchemaState::databaseIsEmpty()) {
            $this->warn('The database holds no tables yet, so there is nothing to back up: the backup check is skipped.');
        } elseif (! $backup->verifiedWithin($release, $minutes)) {
            $this->line("No verified pre-migration package newer than {$minutes} minutes; making and verifying one now.");
            try {
                $backup->makeAndVerify($release);
            } catch (BackupUnavailable $e) {
                return $this->refused('Refused: '.$e->getMessage());
            }
            if (! $backup->verifiedWithin($release, $minutes)) {
                return $this->refused('Refused: the pre-migration package is not verified.');
            }
        }

        $login = (string) config('database.connections.'.self::CONNECTION.'.username');
        if ($disposable && $login === '') {
            // A disposable database has no separate login: the migration connection is a copy of the default one.
            config(['database.connections.'.self::CONNECTION => config('database.connections.'.config('database.default'))]);
        }
        if (! $disposable) {
            if ($login === '' || (string) config('database.connections.'.self::CONNECTION.'.password') === '') {
                return $this->refused('Refused: the migration login (DB_MIGRATOR_*) is not configured.');
            }
            if ($login === (string) config('database.connections.'.config('database.default').'.username')) {
                return $this->refused('Refused: the migration login must not be the runtime login.');
            }
        }

        $this->line('Pending migrations ('.count($pending).'):');
        foreach ($pending as $name) {
            $this->line("  {$name}");
        }

        // Laravel's migrator, on the migration connection, never through the `migrate` command or the guard.
        $migrator->usingConnection(self::CONNECTION, function () use ($migrator) {
            if (! $migrator->repositoryExists()) {
                $migrator->getRepository()->createRepository();
            }
            $migrator->setOutput($this->output)->run([...$migrator->paths(), database_path('migrations')], ['pretend' => false, 'step' => false]);
        });
        DB::purge(self::CONNECTION);

        $left = SchemaState::pending();
        if ($left !== []) {
            return [false, count($left).' migration(s) still pending after the run.'];
        }

        $report = (new IntegrityChecks)->run();
        foreach ($report->warnings as $warning) {
            $this->warn("  warn  {$warning}");
        }
        foreach ($report->problems as $problem) {
            $this->error("  FAIL  {$problem}");
        }
        $summary = count($pending).' migration(s) run for release '.substr($release, 0, 12).'; integrity: '.$report->summary().'.';
        if (Schema::hasTable('activity_log')) {
            Activity::log('app:migrate', null, ['migrations' => [null, $pending], 'release' => [null, $release], 'integrity_ok' => [null, $report->ok()]], userId: null);
        }
        if (! $report->ok()) {
            $this->error('The migrations ran but the integrity checks failed. Fix forward with a new migration; never roll back.');

            return [false, $summary];
        }
        $this->info($summary);

        return [true, $summary];
    }

    /** @return array{0: bool, 1: string} */
    private function refused(string $message): array
    {
        $this->error($message);

        return [false, $message];
    }

    private function refuse(string $message): int
    {
        $this->error($message);

        return self::FAILURE;
    }
}
