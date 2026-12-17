<?php

namespace App\Backup\Recovery;

use App\Backup\BackupCatalog;
use App\Backup\BackupService;
use App\Backup\Database;
use App\Backup\Faults;
use App\Backup\OpsProgress;
use App\Backup\Pg;
use App\Backup\Recoveries;
use App\Backup\Redact;
use App\Backup\Refusal;
use App\Backup\SimulatedCrash;
use App\Backup\Volume;
use App\Domain\Numbering\NumberingGuard;
use App\Http\Controllers\HealthController;
use App\Ops\Integrity;
use App\Ops\OperationsBusy;
use App\Ops\OperationsLease;
use App\Ops\OperationsLock;
use App\Ops\SystemRuns;
use App\Support\Activity;
use App\Support\DataProtection;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * The owner's recovery (docs/10 §9, T-BAK-04, T-BAK-05) as fixed operations of the ops container, never free SQL or shell.
 * It holds the operations lock for the whole run, records every phase durably in `recovery/{id}/state.json` before the
 * phase starts (the database is swapped, so no table can carry this), logs each phase, and gives every phase a time budget.
 *
 *   accepted → preflight → maintenance → drain → safety_backup → restore_db → restore_files → validate → numbering
 *   → files_link → cutover_db → guard → verify → finish → (the owner closes it)
 *
 * Everything up to `files_link` happens in an isolated database `{live}_restore_{id}` and a folder `restore/{id}/`, so a
 * failure leaves the live database and files exactly as they were and lifts maintenance. The cutover renames the live
 * database to `{live}_pre_restore_{id}` and the restored one to `{live}`; if anything after it fails the renames are undone,
 * and if they cannot be undone the recovery says so (`attention`) and keeps the previous database untouched. A crash is
 * decided from the real database names on restart ({@see self::resume()}): before the renames it rolls back, after them it
 * rolls forward. Lessons from Kasir Latansa's recovery are applied: phases are recorded durably, an undo that fails is
 * retried and reported honestly, files are moved with a journal, the restored generation is verified after the switch, and
 * writes are drained before it.
 *
 * Rehearsal mode (docs/07 §6, G-10) runs the same steps up to the numbering check in the isolated copy, without closing the
 * application, taking a safety backup or cutting over, records the result and removes the copy.
 */
final class RecoveryRunner
{
    /** Phase → Indonesian step name shown on S-76. */
    public const STEPS = [
        'accepted' => 'Diterima',
        'preflight' => 'Pemeriksaan awal',
        'maintenance' => 'Aplikasi disiagakan',
        'drain' => 'Menunggu pekerjaan selesai',
        'safety_backup' => 'Cadangan pengaman',
        'restore_db' => 'Memulihkan database terpisah',
        'restore_files' => 'Memulihkan file terpisah',
        'validate' => 'Memeriksa hasil',
        'numbering' => 'Mencocokkan penomoran',
        'files_link' => 'Menambah file',
        'cutover_db' => 'Mengganti data',
        'guard' => 'Mengunci penomoran',
        'verify' => 'Memverifikasi',
        'finish' => 'Selesai',
    ];

    private float $phaseStarted = 0.0;

    private ?string $currentPhase = null;

    private bool $rowDetached = false;

    public function __construct(private readonly OperationsLock $lock, private readonly BackupService $backups) {}

    /**
     * Runs an accepted (queued) recovery and returns how it ended: `awaiting_close`, `rehearsal_done`, `failed`, `rolled_back`
     * or `attention`.
     *
     * @throws OperationsBusy when another job holds the lock
     */
    public function run(string $id, ?int $requestId = null): string
    {
        $control = RecoveryControl::find($id) ?? throw new RuntimeException('Unknown recovery.');
        $state = $control->state();
        if (($state['status'] ?? null) !== 'queued') {
            return (string) ($state['status'] ?? 'attention');
        }
        try {
            $lease = $this->lock->acquire('recovery', [
                'requested_by' => $state['requested_by'] ?? null,
                'request_id' => $requestId,
                'release' => (string) config('app.version'),
                'payload' => ['recovery' => $id, 'mode' => $state['mode'] ?? 'recovery'],
            ]);
        } catch (OperationsBusy $e) {
            $control->update(['status' => 'failed', 'error' => ['code' => 'OPS_BUSY', 'detail' => 'The operations lock was taken.', 'phase' => 'accepted'], 'finished_at' => gmdate('c')]);
            $this->removeStaging($state);
            throw $e;
        }
        $this->rowDetached = false;
        $control->update(['status' => 'running']);
        $this->guarded($control, $lease, fn () => $this->execute($control, $lease));

        return (string) ($control->state()['status'] ?? 'attention');
    }

    /**
     * After a restart of the ops container: decides from the recorded phase and the real database names what happened and
     * either rolls the recovery back (nothing was switched) or forward (the restored database is live).
     */
    public function resume(string $id): void
    {
        $control = RecoveryControl::find($id);
        if ($control === null || ($control->state()['status'] ?? null) !== 'running') {
            return;
        }
        $state = $control->state();
        $names = $state['names'] ?? null;
        $databases = new RecoveryDatabases;
        // The live name may not exist yet (between the two renames), so the disposable check of the fallback login is pinned.
        Database::pin(true);
        try {
            $cutover = $state['cutover'] ?? null;
            // Between the two renames there is no live database, and the lease needs one: finish the second rename first.
            if (is_array($names) && in_array($cutover, ['started', 'live_renamed'], true) && $databases->oid($names['live']) === null
                && $databases->exists($names['pre_restore']) && $databases->exists($names['restore'])) {
                $databases->rename($names['restore'], $names['live']);
                $control->update(['cutover' => 'switched']);
            }
            // The swap closes the live database to connections; a crash may have left it closed, and the lease below needs it.
            if (is_array($names) && $cutover !== null && $databases->exists($names['live'])) {
                $databases->allowConnections($names['live'], true);
            }
            // A crash after the drain left the original database fenced: before the cutover it is rolled back, and the lease
            // below needs the application's login on it (LJ-016).
            if (is_array($names)) {
                $this->unfence($control, $databases);
            }
            $lease = $this->lock->acquire('recovery', [
                'requested_by' => $state['requested_by'] ?? null,
                'release' => (string) config('app.version'),
                'payload' => ['recovery' => $id, 'mode' => $state['mode'] ?? 'recovery', 'resumed' => true],
            ]);
        } catch (Throwable $e) {
            Database::pin(false);
            throw $e;
        }
        $this->rowDetached = false;
        $this->guarded($control, $lease, function () use ($control, $lease, $databases) {
            $state = $control->state();
            $names = $state['names'] ?? throw new Refusal('RECOVERY_INTERRUPTED', [], 'The ops process stopped before the recovery recorded its databases.');
            $live = $databases->oid($names['live']);
            $cutover = $state['cutover'] ?? null;

            if ($live !== null && $live === ($state['restored_oid'] ?? null) && $databases->exists($names['pre_restore'])) {
                // The restored database is live: roll forward.
                $this->afterCutover($control, $lease, $this->manifest($state));

                return;
            }
            if ($cutover === null || $live === ($state['live_oid_before'] ?? null)) {
                // Nothing was switched: the live database is untouched. Roll back and let the owner start again.
                throw new Refusal('RECOVERY_INTERRUPTED', [], 'The ops process stopped before the cutover.');
            }
            throw new Refusal('RECOVERY_ATTENTION', [], 'The database names do not match any known state of this recovery.');
        });
    }

    /** The owner closes a finished recovery: pruning resumes; the previous database and the safety package are never deleted. */
    public function close(string $id, ?int $userId = null): void
    {
        $control = RecoveryControl::find($id) ?? throw new RuntimeException('Unknown recovery.');
        $control->update(['status' => 'closed', 'closed_at' => gmdate('c')]);
        Activity::log('A-BAK-15', null, ['status' => ['awaiting_close', 'closed']], "recovery {$id}", userId: $userId);
    }

    /** @param  callable(): void  $work */
    private function guarded(RecoveryControl $control, OperationsLease $lease, callable $work): void
    {
        try {
            $work();
        } catch (SimulatedCrash $e) {
            // A real crash leaves the state as it is; the locks end with the process.
            $lease->abandon();
            throw $e;
        } catch (Throwable $e) {
            $this->failure($control, $lease, $e);
        } finally {
            Database::pin(false);
        }
    }

    private function execute(RecoveryControl $control, OperationsLease $lease): void
    {
        $state = $control->state();
        $id = $control->id;
        $rehearsal = ($state['mode'] ?? 'recovery') === 'rehearsal';
        $manifest = $this->manifest($state);
        $databases = new RecoveryDatabases;
        $names = ['live' => RecoveryDatabases::live(), 'restore' => RecoveryDatabases::restoreName($id), 'pre_restore' => RecoveryDatabases::preRestoreName($id)];
        $control->update(['names' => $names, 'was_marked' => DataProtection::marked()]);
        $staging = $this->staging($state);
        $restoreFiles = Volume::filesRoot().'/restore/'.$id;
        $owner = $this->ownerRole();

        $this->enter($control, $lease, 'preflight');
        $this->preflight($state, $manifest, $databases, $names, $staging);

        if (! $rehearsal) {
            $this->enter($control, $lease, 'maintenance');
            Recoveries::enterMaintenance($id);
            $this->enter($control, $lease, 'drain');
            $this->drain($databases, $names['live']);
            $this->fence($control, $databases, $names['live']);
            $this->enter($control, $lease, 'safety_backup');
            try {
                $package = $this->backups->runLocked('pre_recovery', $state['requested_by'] ?? null, $lease);
            } catch (Throwable $e) {
                if ($e instanceof SimulatedCrash) {
                    throw $e;
                }
                throw new Refusal('SAFETY_BACKUP_FAILED', [], BackupService::reason($e));
            }
            $control->update(['safety_package' => $package->file_name]);
        }

        $this->enter($control, $lease, 'restore_db');
        $databases->createLike($id, $owner);
        $control->update(['restore_db_created' => true]);
        Pg::restore($staging.'/db.dump', $names['restore'], $owner, (int) config('ops.backups.step_seconds.restore_db'));
        $this->finishRestoredDatabase($databases, $names, $id, $owner);

        $this->enter($control, $lease, 'restore_files');
        $this->copyFiles($staging.'/files', $restoreFiles, $manifest);

        $this->enter($control, $lease, 'validate');
        $restored = RecoveryDatabases::connectionTo($names['restore']);
        $problems = $this->validate($restored, $manifest, $staging.'/files');
        if ($problems !== []) {
            throw new Refusal('VALIDATION_FAILED', ['alasan' => mb_substr($problems[0], 0, 200)], implode(' | ', array_slice($problems, 0, 5)));
        }

        $this->enter($control, $lease, 'numbering');
        $plan = RecoveryNumbering::plan($restored, DB::connection(), Volume::filesRoot(), $restoreFiles);
        RecoveryNumbering::applyToRestored($restored, $plan, $id);
        self::closeCarriedOverRequests($restored, $id);
        $control->update(['numbering' => $plan, 'guard' => ['target' => $plan['guard_target'], 'applied' => false]]);
        if ($plan['locked']) {
            $control->update(['warnings' => [...($state['warnings'] ?? []), 'Penomoran terkunci: '.$plan['reason']]]);
        }

        if ($rehearsal) {
            $this->finishRehearsal($control, $lease, $databases, $manifest);

            return;
        }

        $this->enter($control, $lease, 'files_link');
        (new FileJournal(RecoveryControl::directory($id).'/files.journal.json', Volume::filesRoot(), $restoreFiles))->apply($manifest['files']);

        $this->enter($control, $lease, 'cutover_db');
        $this->cutover($control, $lease, $databases, $names);
        $this->afterCutover($control, $lease, $manifest);
    }

    /** Guard, verification and the end of a recovery whose restored database is already the live one. */
    private function afterCutover(RecoveryControl $control, OperationsLease $lease, array $manifest): void
    {
        // The previous database was closed to connections for the swap; it is kept whole and can be inspected again.
        $names = $control->state()['names'] ?? null;
        if (is_array($names)) {
            $this->safely(fn () => (new RecoveryDatabases)->allowConnections($names['pre_restore'], true));
        }
        $this->enter($control, $lease, 'guard');
        $this->applyGuard($control);

        $this->enter($control, $lease, 'verify');
        $warnings = $this->verify($control, $manifest);

        $this->enter($control, $lease, 'finish');
        $state = $control->state();
        BackupCatalog::sync();
        $this->consolidateLog($control);
        $control->update([
            'status' => 'awaiting_close',
            'warnings' => [...($state['warnings'] ?? []), ...$warnings],
            'result' => $this->summary($manifest),
            'finished_at' => gmdate('c'),
        ]);
        Recoveries::leaveMaintenance();
        $this->removeStaging($state);
        $this->currentPhase = null;
        $lease->release(true, 'Pemulihan selesai: menunggu penutupan oleh Owner.');
    }

    // ---- phases -------------------------------------------------------------------------------------------------------

    private function preflight(array $state, array $manifest, RecoveryDatabases $databases, array $names, string $staging): void
    {
        if (! is_file($staging.'/db.dump')) {
            throw new Refusal('RESTORE_FAILED', [], 'The extracted package is missing.');
        }
        // The staging was checked when the owner checked the package, possibly hours ago: every file again against the manifest.
        $expected = ['db.dump' => $manifest['db']['sha256']];
        foreach ($manifest['files'] as $file) {
            $expected[$file['path']] = $file['sha256'];
        }
        foreach ($expected as $path => $sha256) {
            $file = $staging.'/'.$path;
            if (! is_file($file) || ! hash_equals($sha256, (string) hash_file('sha256', $file))) {
                throw new Refusal('RESTORE_FAILED', [], "The extracted package no longer matches its manifest: {$path}");
            }
        }
        if ($databases->exists($names['restore']) || $databases->exists($names['pre_restore'])) {
            throw new Refusal('RESTORE_FAILED', [], 'A database of this recovery exists already.');
        }
        $needed = Recoveries::needed($databases->size($names['live']), (int) ($state['package_size'] ?? 0));
        $free = Volume::freeBytes();
        if ($free < $needed) {
            throw new Refusal('DISK_SPACE', ['perlu' => Volume::format($needed), 'tersedia' => Volume::format($free)], 'Not enough free space for the recovery.');
        }
    }

    /** Waits for the runtime sessions to finish their work; ends the rest. Writes have stopped when this returns. */
    private function drain(RecoveryDatabases $databases, string $live): void
    {
        $own = (int) DB::scalar('select pg_backend_pid()');
        // Sessions get three quarters of the phase's time to finish by themselves; the rest is for ending them.
        $deadline = microtime(true) + 0.75 * (float) config('ops.backups.step_seconds.drain');
        while ($databases->busyRuntimeSessions($live, $own) > 0) {
            if (microtime(true) > $deadline) {
                // What is still running is ended: its transaction rolls back, so no write is half done.
                $databases->terminateRuntimeSessions($live, $own);
                usleep(500_000);
                if ($databases->busyRuntimeSessions($live, $own) > 0) {
                    throw new Refusal('DRAIN_TIMEOUT', [], 'Runtime sessions did not end.');
                }
                break;
            }
            usleep(250_000);
        }
    }

    /**
     * Closes the live database to the application once the drain is over (LJ-016): a request that passed the maintenance
     * check before it began, and whose session was idle during the drain, could otherwise still commit a write that is in
     * neither the safety package nor the restored database. Who lost CONNECT is recorded before anything is revoked, with
     * the oid of the database, so that an undo (or a restart after a crash) gives it back to exactly that database.
     */
    private function fence(RecoveryControl $control, RecoveryDatabases $databases, string $live): void
    {
        $control->update(['fence' => ['oid' => $databases->oid($live), 'holders' => $databases->fenceHolders($live)]]);
        $databases->fence($live, $control->state()['fence']['holders'], (int) DB::scalar('select pg_backend_pid()'));
        Faults::check('recovery.fenced');
    }

    /**
     * Gives the application its CONNECT back on the original database, when that database is live again (a failure or a
     * restart before the cutover, or an undone cutover). A restored database that went live has its own grants; the
     * previous one stays closed to the application. Idempotent.
     */
    private function unfence(RecoveryControl $control, RecoveryDatabases $databases): void
    {
        $state = $control->state();
        $fence = $state['fence'] ?? null;
        $live = $state['names']['live'] ?? null;
        if (! is_array($fence) || ($fence['holders'] ?? []) === [] || ($fence['released'] ?? false) || $live === null) {
            return;
        }
        if ($databases->oid($live) !== ($fence['oid'] ?? null)) {
            return;
        }
        $databases->unfence($live, $fence['holders']);
        $control->update(['fence' => [...$fence, 'released' => true]]);
    }

    /** Production mark and generation marker on the copy, and (when the roles exist) the grants of docs/10 §2. */
    private function finishRestoredDatabase(RecoveryDatabases $databases, array $names, string $id, ?string $owner): void
    {
        $mark = $databases->comment($names['live']);
        $databases->setComment($names['restore'], trim(($mark ?? '').' latansajogja-restore:'.$id));
        if ($owner !== null) {
            $this->applyGrants($names['restore']);
        }
        Faults::check('recovery.restore_db.done');
    }

    /**
     * A package is made under the operations lock, so its dump holds the `running` row of the backup that made it. No
     * process belongs to that row, or to any `queued` one, in the restored database: left open they would read *Proses lain sedang berjalan* and *Cadangan sedang
     * berjalan* after the switch, and a `queued` one would run again (LJ-024). They are closed in the copy, before the
     * switch, with a message that says why; the count of rows is unchanged, so the manifest check above still holds.
     */
    public static function closeCarriedOverRequests(Connection $restored, string $id): int
    {
        $closed = 0;
        if ($restored->getSchemaBuilder()->hasTable('ops_requests')) {
            $closed += $restored->table('ops_requests')->whereIn('status', ['queued', 'running'])->update([
                'status' => 'failed',
                'message' => SystemRuns::CARRIED_OVER_PREFIX."{$id}: baris ini ikut tersalin dari cadangan; prosesnya tidak berjalan di database ini.",
                'finished_at' => now(),
            ]);
        }
        if ($restored->getSchemaBuilder()->hasTable('system_runs')) {
            $restored->table('system_runs')->whereNull('finished_at')->update([
                'ok' => false,
                'message' => SystemRuns::CARRIED_OVER_PREFIX."{$id}: baris ini ikut tersalin dari cadangan.",
                'finished_at' => now(),
            ]);
        }

        return $closed;
    }

    /** The grants of database/sql/roles.sql that the owner role itself can give, for the restored database. */
    private function applyGrants(string $database): void
    {
        $connection = RecoveryDatabases::connectionTo($database, 'restore_grants');
        $login = (string) config('database.connections.'.config('database.default').'.username');
        $statements = [
            'revoke create on schema public from public',
            'grant usage on schema public to '.RecoveryDatabases::quote($login),
            'revoke all on all tables in schema public from '.RecoveryDatabases::quote($login),
            'grant select, insert, update, delete on all tables in schema public to '.RecoveryDatabases::quote($login),
            'grant usage, select, update on all sequences in schema public to '.RecoveryDatabases::quote($login),
        ];
        foreach ($statements as $statement) {
            $connection->unprepared($statement);
        }
        $databases = new RecoveryDatabases;
        foreach (['latansajogja_migrator', 'latansajogja_app', 'latansajogja_backup', 'latansajogja_recovery'] as $role) {
            $databases->grantConnect($database, $role);
        }
    }

    /** Copies the extracted files into `restore/{id}/` on the files volume, each checked against its hash. */
    private function copyFiles(string $from, string $to, array $manifest): void
    {
        Volume::directory($to);
        foreach ($manifest['files'] as $file) {
            $relative = substr($file['path'], strlen('files/'));
            $target = $to.'/'.$relative;
            Volume::directory(dirname($target));
            if (! copy($from.'/'.$relative, $target) || ! hash_equals($file['sha256'], (string) hash_file('sha256', $target))) {
                throw new Refusal('RESTORE_FAILED', [], "A file could not be restored intact: {$relative}");
            }
        }
        Faults::check('recovery.restore_files.done');
    }

    /**
     * Row counts equal to the manifest, and `app:integrity` on the restored copy: balances, money invariants, document files
     * and hashes, photos, users and permissions.
     *
     * @return list<string> the problems found
     */
    private function validate(Connection $restored, array $manifest, string $filesRoot): array
    {
        $problems = [];
        foreach ($manifest['row_counts'] as $table => $expected) {
            if (preg_match('/^[a-z0-9_]+$/', (string) $table) !== 1) {
                $problems[] = "unsafe table name in the manifest: {$table}";

                continue;
            }
            $actual = (int) $restored->scalar('select count(*) from "'.$table.'"');
            if ($actual !== $expected) {
                $problems[] = "table {$table} has {$actual} row(s), the package says {$expected}";
            }
        }
        Faults::check('recovery.validate.counted');
        $report = DB::usingConnection('restore_check', fn () => (new Integrity(true, $filesRoot, olderSchemaAllowed: true))->run());
        foreach ($report->problems as $problem) {
            $problems[] = $problem;
        }

        return $problems;
    }

    private function finishRehearsal(RecoveryControl $control, OperationsLease $lease, RecoveryDatabases $databases, array $manifest): void
    {
        $state = $control->state();
        $this->enter($control, $lease, 'finish');
        $this->removeScratch($control->id, $databases);
        Volume::removeTree(Volume::filesRoot().'/restore/'.$control->id);
        $this->removeStaging($state);
        $control->update(['status' => 'rehearsal_done', 'result' => $this->summary($manifest), 'finished_at' => gmdate('c')]);
        $this->currentPhase = null;
        $lease->release(true, 'Latihan pemulihan selesai: database dan folder terpisah dihapus.');
    }

    // ---- cutover ------------------------------------------------------------------------------------------------------

    private function cutover(RecoveryControl $control, OperationsLease $lease, RecoveryDatabases $databases, array $names): void
    {
        $control->update([
            'restored_oid' => $databases->oid($names['restore']),
            'live_oid_before' => $databases->oid($names['live']),
            'cutover' => 'started',
        ]);
        Faults::check('recovery.cutover.start');

        // The advisory lock and the running row belong to the database that is about to be renamed away.
        Database::pin(true);
        $lease->detachDatabase();
        $this->rowDetached = true;
        $this->dropRuntimeConnections();
        try {
            $databases->allowConnections($names['live'], false);
            $databases->terminate($names['live']);
            Faults::check('recovery.cutover.before_rename_1');
            $databases->rename($names['live'], $names['pre_restore']);
            $control->update(['cutover' => 'live_renamed']);
            Faults::check('recovery.cutover.between');
            $databases->rename($names['restore'], $names['live']);
            $control->update(['cutover' => 'switched']);
            Faults::check('recovery.cutover.after_rename_2');
        } catch (SimulatedCrash $e) {
            throw $e;
        } catch (Throwable $e) {
            $this->undoRenames($control, $databases);
            $this->unfence($control, $databases);
            $this->reconnect($lease);
            throw new Refusal('CUTOVER_FAILED', [], Redact::message($e->getMessage()));
        }

        $this->reconnect($lease);
        try {
            $this->verifyGeneration($control->state());
        } catch (Throwable $e) {
            if ($e instanceof SimulatedCrash) {
                throw $e;
            }
            $this->dropRuntimeConnections();
            $this->undoRenames($control, $databases);
            $this->unfence($control, $databases);
            $this->reconnect($lease);
            throw new Refusal('VERIFY_FAILED', [], Redact::message($e->getMessage()));
        }
    }

    /**
     * Brings the database names back to what they were before the cutover, whichever of its steps got through. Each rename
     * is retried; when the names cannot be restored the recovery is reported as needing attention and nothing is dropped.
     */
    private function undoRenames(RecoveryControl $control, RecoveryDatabases $databases): void
    {
        $state = $control->state();
        $names = $state['names'];
        $attempt = function (callable $step): void {
            $last = null;
            for ($try = 0; $try < 4; $try++) {
                try {
                    $step();

                    return;
                } catch (Throwable $e) {
                    $last = $e;
                    usleep(300_000);
                }
            }
            throw $last;
        };

        $attempt(function () use ($databases, $names, $state) {
            Faults::check('recovery.undo.attempt');
            $live = $databases->oid($names['live']);
            $before = $state['live_oid_before'] ?? null;
            if ($live !== null && $live === ($state['restored_oid'] ?? null) && $databases->exists($names['pre_restore'])) {
                // Fully switched: the restored copy goes back to its own name first.
                $databases->terminate($names['live']);
                $databases->rename($names['live'], $names['restore']);
                $live = null;
            }
            if ($live === null && $databases->exists($names['pre_restore'])) {
                $databases->rename($names['pre_restore'], $names['live']);
            }
            if ($databases->oid($names['live']) !== $before) {
                throw new RuntimeException('The previous database is not under its name yet.');
            }
            $databases->allowConnections($names['live'], true);
        });
        $control->update(['cutover' => 'undone']);
    }

    private function verifyGeneration(array $state): void
    {
        $row = DB::selectOne("select oid::int as oid, shobj_description(oid, 'pg_database') as comment, datname from pg_database where datname = current_database()");
        if ($row === null || (int) $row->oid !== (int) ($state['restored_oid'] ?? -1)) {
            throw new RuntimeException('The database at the live name is not the restored one.');
        }
        if (! str_contains((string) $row->comment, 'latansajogja-restore:'.$state['id'])) {
            throw new RuntimeException('The restored database has no generation marker.');
        }
        Faults::check('recovery.verify_generation');
    }

    /**
     * Raises the live numbering guard to the reconciled target (never lowers it), remembering exactly what to undo. The file may
     * be unreadable (that is why the numbering may be `locked`): its raw content is kept as it was, whatever it is.
     */
    private function applyGuard(RecoveryControl $control): void
    {
        $state = $control->state();
        $guard = $state['guard'] ?? ['target' => 0, 'applied' => false];
        if ($guard['applied'] ?? false) {
            return;
        }
        $path = Volume::filesRoot().'/'.NumberingGuard::PATH;
        $guard['existed'] = is_file($path);
        $guard['before_raw'] = $guard['existed'] ? (string) file_get_contents($path) : null;
        $control->update(['guard' => $guard]);
        NumberingGuard::raise((int) $guard['target']);
        $guard['after'] = trim((string) file_get_contents($path));
        $guard['applied'] = true;
        $control->update(['guard' => $guard]);
        Faults::check('recovery.guard.applied');
    }

    /** @return list<string> warnings */
    private function verify(RecoveryControl $control, array $manifest): array
    {
        $warnings = [];
        $health = app(HealthController::class)->up();
        if ($health->getStatusCode() !== 200) {
            $content = (string) $health->getContent();
            if (! str_contains($content, 'SCHEMA_BEHIND')) {
                throw new Refusal('VERIFY_FAILED', [], 'The health check answers '.$health->getStatusCode());
            }
            $warnings[] = 'Cadangan ini dari versi aplikasi yang lebih lama: jalankan migrasi (app:migrate) sebelum aplikasi dinyatakan sehat.';
        }
        $report = (new Integrity(false, null, olderSchemaAllowed: true))->run();
        if (! $report->ok()) {
            throw new Refusal('VERIFY_FAILED', [], implode(' | ', array_slice($report->problems, 0, 5)));
        }
        foreach ($report->warnings as $warning) {
            $warnings[] = $warning;
        }
        foreach (['companies', 'users', 'documents'] as $table) {
            if (isset($manifest['row_counts'][$table]) && (int) DB::table($table)->count() < $manifest['row_counts'][$table]) {
                throw new Refusal('VERIFY_FAILED', [], "Table {$table} has fewer rows than the package after the switch.");
            }
        }
        if (DataProtection::marked() !== (bool) ($control->state()['was_marked'] ?? false)) {
            throw new Refusal('VERIFY_FAILED', [], 'The production mark of the database changed.');
        }
        Faults::check('recovery.verify.done');

        return $warnings;
    }

    // ---- failure ------------------------------------------------------------------------------------------------------

    private function failure(RecoveryControl $control, OperationsLease $lease, Throwable $e): void
    {
        $state = $control->state();
        $phase = (string) ($state['phase'] ?? '');
        $code = $e instanceof Refusal ? $e->code() : $this->codeFor($phase);
        $detail = Redact::message($e->getMessage());
        $status = 'failed';
        try {
            $status = $this->undo($control, $state);
        } catch (Throwable $undo) {
            $status = 'attention';
            $code = 'RECOVERY_ATTENTION';
            $detail .= ' | undo: '.Redact::message($undo->getMessage());
        }
        try {
            $control->update(['status' => $status, 'error' => ['code' => $code, 'detail' => $detail, 'phase' => $phase, 'replace' => $e instanceof Refusal && $status !== 'attention' ? $e->replacements() : []], 'finished_at' => gmdate('c')]);
        } catch (Throwable) {
            // The control file is the only record; if it cannot be written the process stops with the original error.
        }
        if ($status !== 'attention' && $this->rowDetached && $lease->requestId !== null) {
            // The running row of the original database was left to it while the lease let go of the database.
            $this->safely(fn () => DB::table('ops_requests')->where('id', $lease->requestId)->where('status', 'running')
                ->update(['status' => 'failed', 'message' => mb_substr($code.': '.$detail, 0, 500), 'finished_at' => now()]));
        }
        if ($status !== 'attention') {
            Recoveries::leaveMaintenance();
            $this->removeStaging($state);
        }
        $this->safely(fn () => Activity::log('A-BAK-14', null, ['status' => [null, $status], 'phase' => [null, $phase]], "{$code}: {$detail}", userId: $state['requested_by'] ?? null));
        $lease->release(false, $code.': '.$detail);
    }

    /**
     * Returns every live thing to what it was before this recovery. Idempotent. Returns the final status: `failed` when
     * nothing live had been switched, `rolled_back` when a cutover was undone, `attention` when it could not be.
     */
    private function undo(RecoveryControl $control, array $state): string
    {
        $databases = new RecoveryDatabases;
        $status = 'failed';
        $cutover = $state['cutover'] ?? null;
        if (in_array($cutover, ['started', 'live_renamed', 'switched', 'undone'], true)) {
            $this->dropRuntimeConnections();
            $this->undoRenames($control, $databases);
            $this->unfence($control, $databases);
            $this->reconnectDefault();
            $status = 'rolled_back';
        }
        $this->unfence($control, $databases);
        $guard = $control->state()['guard'] ?? [];
        if (($guard['applied'] ?? false) === true) {
            $this->undoGuard($control, $guard);
        }
        $id = $control->id;
        $journal = RecoveryControl::directory($id).'/files.journal.json';
        if (is_file($journal)) {
            (new FileJournal($journal, Volume::filesRoot(), Volume::filesRoot().'/restore/'.$id))->rollback();
        }
        // The isolated copy is this recovery's own: it is dropped by name, never anything else.
        $this->removeScratch($id, $databases);
        Volume::removeTree(Volume::filesRoot().'/restore/'.$id);

        return $status;
    }

    private function undoGuard(RecoveryControl $control, array $guard): void
    {
        $path = Volume::filesRoot().'/'.NumberingGuard::PATH;
        // Only what this recovery wrote is taken back: a guard raised by anything since is left as it is.
        if (is_file($path) && trim((string) file_get_contents($path)) === (string) ($guard['after'] ?? null)) {
            if ($guard['existed'] ?? false) {
                file_put_contents($path, (string) ($guard['before_raw'] ?? ''));
            } else {
                @unlink($path);
            }
        }
        $guard['applied'] = false;
        $control->update(['guard' => $guard]);
    }

    private function removeScratch(string $id, RecoveryDatabases $databases): void
    {
        $this->safely(fn () => $databases->dropScratch($id));
    }

    private function codeFor(string $phase): string
    {
        return match ($phase) {
            'safety_backup' => 'SAFETY_BACKUP_FAILED',
            'validate' => 'VALIDATION_FAILED',
            'numbering' => 'NUMBERING_FAILED',
            'cutover_db', 'guard' => 'CUTOVER_FAILED',
            'verify' => 'VERIFY_FAILED',
            'drain' => 'DRAIN_TIMEOUT',
            default => 'RESTORE_FAILED',
        };
    }

    // ---- helpers ------------------------------------------------------------------------------------------------------

    /** Records that `$phase` starts (durably), checks the budget of the one before, and reports progress. */
    private function enter(RecoveryControl $control, OperationsLease $lease, string $phase): void
    {
        $this->checkBudget();
        $control->phase($phase, self::STEPS[$phase] ?? $phase);
        $this->currentPhase = $phase;
        $this->phaseStarted = microtime(true);
        $steps = array_values(self::STEPS);
        if (! $this->rowDetached) {
            OpsProgress::set($lease->requestId, 'recovery', $steps, (int) array_search($phase, array_keys(self::STEPS), true), $control->id);
        }
        $this->safely(fn () => Activity::log('A-BAK-14', null, ['phase' => [null, $phase]], self::STEPS[$phase] ?? $phase, userId: $control->state()['requested_by'] ?? null));
        Faults::check('recovery.'.$phase);
    }

    /** A phase that ran longer than its budget stops the recovery before the next phase starts (docs/10 §9: a limit per step). */
    private function checkBudget(): void
    {
        if ($this->currentPhase === null) {
            return;
        }
        $limits = (array) config('ops.backups.step_seconds');
        $budget = (float) ($limits[$this->currentPhase] ?? $limits['default']);
        $took = microtime(true) - $this->phaseStarted;
        $phase = $this->currentPhase;
        $this->currentPhase = null;
        if ($took > $budget) {
            throw new Refusal('STEP_TIMEOUT', [], "Phase {$phase} took ".round($took).' s, over its '.round($budget).' s limit.');
        }
    }

    /** @return array<string, mixed> */
    private function manifest(array $state): array
    {
        $manifest = json_decode((string) @file_get_contents((string) ($state['manifest_path'] ?? '')), true);
        if (! is_array($manifest)) {
            throw new Refusal('RESTORE_FAILED', [], 'The checked manifest is missing.');
        }

        return $manifest;
    }

    private function staging(array $state): string
    {
        return rtrim((string) $state['staging'], '/');
    }

    private function removeStaging(array $state): void
    {
        if (isset($state['staging']) && is_string($state['staging']) && str_starts_with($state['staging'], Volume::incoming().'/')) {
            Volume::removeTree($state['staging']);
        }
    }

    private function ownerRole(): ?string
    {
        $role = config('ops.backups.owner_role');

        return is_string($role) && $role !== '' ? $role : null;
    }

    /** What the owner reads when it is over: the package and the counts per area. */
    private function summary(array $manifest): array
    {
        $counts = $manifest['row_counts'];

        return [
            'package_created_at' => $manifest['created_at']['utc'],
            'companies' => $counts['companies'] ?? 0,
            'projects' => $counts['projects'] ?? 0,
            'documents' => $counts['documents'] ?? 0,
            'stock_records' => $counts['stock_records'] ?? 0,
            'files' => count($manifest['files']),
        ];
    }

    /**
     * The phases were logged in the database that was live then, and the request row stayed with it; the new live database
     * gets one activity entry per phase up to the switch and one `ops_requests` row for the recovery (docs/10 §9: each step is
     * logged in `activity_log` and `ops_requests`).
     */
    private function consolidateLog(RecoveryControl $control): void
    {
        $state = $control->state();
        if ($state['activity_consolidated'] ?? false) {
            return;
        }
        $this->safely(function () use ($control, $state) {
            $user = $state['requested_by'] ?? null;
            // The requester may not exist in an older package: the entry is kept, without the link.
            $user = $user !== null && DB::table('users')->where('id', $user)->exists() ? (int) $user : null;
            $before = array_slice(array_keys(self::STEPS), 0, (int) array_search('cutover_db', array_keys(self::STEPS), true) + 1);
            foreach ($state['steps'] ?? [] as $step) {
                if (! in_array($step['phase'], $before, true)) {
                    continue;
                }
                Activity::log('A-BAK-14', null, ['phase' => [null, $step['phase']], 'at' => [null, $step['at']]], "recovery {$control->id}: ".($step['note'] ?? ''), userId: $user);
            }
            $first = $state['steps'][0]['at'] ?? gmdate('c');
            if (! DB::table('ops_requests')->whereRaw("payload->>'recovery' = ?", [$control->id])->exists()) {
                DB::table('ops_requests')->insert([
                    'kind' => 'recovery',
                    'status' => 'done',
                    'requested_by' => $user,
                    'release' => (string) config('app.version'),
                    'holder' => gethostname().':'.getmypid(),
                    'payload' => json_encode(['recovery' => $control->id, 'mode' => $state['mode'] ?? 'recovery', 'steps' => $state['steps'] ?? [], 'safety_package' => $state['safety_package'] ?? null], JSON_THROW_ON_ERROR),
                    'message' => 'Pemulihan selesai: menunggu penutupan oleh Owner.',
                    'started_at' => $first,
                    'finished_at' => now(),
                ]);
            }
            $control->update(['activity_consolidated' => true]);
        });
    }

    private function dropRuntimeConnections(): void
    {
        foreach (['backup', 'migrator', 'restore_check', 'restore_grants'] as $name) {
            DB::purge($name);
        }
        DB::purge();
    }

    /** After the swap (or its undo): a fresh connection to the database at the live name, and the advisory lock again. */
    private function reconnect(OperationsLease $lease): void
    {
        $this->reconnectDefault();
        $lease->reattachDatabase();
    }

    private function reconnectDefault(): void
    {
        DB::purge();
        DB::reconnect();
    }

    private function safely(callable $work): void
    {
        try {
            $work();
        } catch (SimulatedCrash $e) {
            throw $e;
        } catch (Throwable) {
            // A log entry never decides the outcome of a recovery.
        }
    }
}
