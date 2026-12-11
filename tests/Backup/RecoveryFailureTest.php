<?php

use App\Backup\Database;
use App\Backup\Faults;
use App\Backup\PackageBuilder;
use App\Backup\Recoveries;
use App\Backup\Recovery\RecoveryControl;
use App\Backup\Recovery\RecoveryDatabases;
use App\Backup\Recovery\RecoveryRunner;
use App\Backup\SimulatedCrash;
use App\Backup\Volume;
use App\Models\Product;
use App\Ops\OperationsLock;
use App\Support\ProductPhotos;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BackupWorld;

/*
| T-BAK-05: a recovery that fails at any step leaves the live database and the live files exactly as they were, lifts
| maintenance, frees the lock and says why; a crash is decided from the real database names on the next start (rolled back
| before the cutover, forward after it); a second rename that fails is undone, retried and reported honestly. Fault
| injection on disposable databases (the lessons of Kasir Latansa's recovery, docs/10 §9).
*/

beforeEach(function () {
    $this->world = BackupWorld::start();
    $this->data = BackupWorld::seedBusiness($this);
    $this->world->recipient();
    $this->packageA = (new PackageBuilder)->build('manual', $this->data['owner']->id);
    // The live system moves on after the package, so that a recovery would visibly lose something.
    BackupWorld::finalDocument($this, $this->data['company'], 'Proyek Dua');
    Product::factory()->create(['name' => 'Pensil', 'code' => Product::generateCode()]);
    // A file the package holds is missing from the live volume, so that the recovery has something to add (and a failure
    // something to take away again).
    $this->lost = ProductPhotos::path(hash('sha256', 'photo-bytes'), 'thumb');
    Storage::disk('local')->delete($this->lost);
    $this->before = $this->world->snapshot();
    $this->accepted = $this->world->accept(Volume::packagePath($this->packageA->file_name));
});

afterEach(function () {
    $this->world->stop();
    if (isset($this->probeRole)) {
        BackupWorld::admin("drop role if exists {$this->probeRole}");
    }
});

/** The live system is exactly what it was before the recovery was accepted, and nothing is left open or running. */
function expectLiveUntouched(): void
{
    expect(test()->world->snapshot())->toEqual(test()->before)
        ->and(Recoveries::maintenance())->toBeNull()
        ->and(OperationsLock::held())->toBeFalse()
        ->and(DB::table('ops_requests')->where('status', 'running')->count())->toBe(0);
    // The lock is really free: both the lock file and the advisory lock can be taken again.
    app(OperationsLock::class)->acquire('backup')->release();
}

test('T-BAK-05 a failure at any step before or during the cutover leaves the live database and files untouched', function (string $point, string $code, string $status) {
    Faults::arm($point);

    $exit = BackupWorld::runRecovery($this->accepted);
    $state = RecoveryControl::find($this->accepted['id'])->state();

    expect(json_encode($state['error']))->toContain($code);
    expect($exit)->toBe(1)->and($state['status'])->toBe($status)->and($state['error']['code'])->toBe($code)
        ->and($state['error']['detail'])->toContain("Injected fault at {$point}");
    expectLiveUntouched();

    // The databases of this recovery are gone or back under their own name: only the live one exists, and it is the same one.
    expect($this->world->snapshot()['databases'])->toBe([$this->world->database]);
    // Staging and the isolated files folder are removed; a failed recovery is not "open", so another can be accepted.
    expect(is_dir($state['staging']))->toBeFalse()->and(is_dir(Volume::filesRoot().'/restore/'.$this->accepted['id']))->toBeFalse()
        ->and(Recoveries::open())->toBe([]);
    // The request row says it failed and why, in the database that is live now; the failure is in the activity log.
    $row = DB::table('ops_requests')->where('id', $this->accepted['request_id'])->first();
    expect($row->status)->toBe('failed')->and($row->message)->toContain($code);
    expect(DB::table('activity_log')->where('action', 'A-BAK-14')->where('reason', 'like', "{$code}:%")->count())->toBe(1);
})->with([
    'preflight' => ['recovery.preflight', 'RESTORE_FAILED', 'failed'],
    'maintenance' => ['recovery.maintenance', 'RESTORE_FAILED', 'failed'],
    'drain' => ['recovery.drain', 'DRAIN_TIMEOUT', 'failed'],
    'safety backup' => ['recovery.safety_backup', 'SAFETY_BACKUP_FAILED', 'failed'],
    'restore db' => ['recovery.restore_db', 'RESTORE_FAILED', 'failed'],
    'restore db done' => ['recovery.restore_db.done', 'RESTORE_FAILED', 'failed'],
    'restore files' => ['recovery.restore_files', 'RESTORE_FAILED', 'failed'],
    'restore files done' => ['recovery.restore_files.done', 'RESTORE_FAILED', 'failed'],
    'validate' => ['recovery.validate', 'VALIDATION_FAILED', 'failed'],
    'validate counted' => ['recovery.validate.counted', 'VALIDATION_FAILED', 'failed'],
    'numbering' => ['recovery.numbering', 'NUMBERING_FAILED', 'failed'],
    'files link' => ['recovery.files_link', 'RESTORE_FAILED', 'failed'],
    'files batch' => ['recovery.files.batch', 'RESTORE_FAILED', 'failed'],
    'cutover phase' => ['recovery.cutover_db', 'CUTOVER_FAILED', 'failed'],
    'cutover start' => ['recovery.cutover.start', 'CUTOVER_FAILED', 'rolled_back'],
    'before the first rename' => ['recovery.cutover.before_rename_1', 'CUTOVER_FAILED', 'rolled_back'],
    'between the renames' => ['recovery.cutover.between', 'CUTOVER_FAILED', 'rolled_back'],
    'after the second rename' => ['recovery.cutover.after_rename_2', 'CUTOVER_FAILED', 'rolled_back'],
    'generation marker' => ['recovery.verify_generation', 'VERIFY_FAILED', 'rolled_back'],
    'guard phase' => ['recovery.guard', 'CUTOVER_FAILED', 'rolled_back'],
    'guard applied' => ['recovery.guard.applied', 'CUTOVER_FAILED', 'rolled_back'],
    'verify phase' => ['recovery.verify', 'VERIFY_FAILED', 'rolled_back'],
    'verify done' => ['recovery.verify.done', 'VERIFY_FAILED', 'rolled_back'],
    'finish phase' => ['recovery.finish', 'RESTORE_FAILED', 'rolled_back'],
])->group('T-BAK-05');

test('T-BAK-05 a file the recovery added is taken away again when it fails after adding it, and nothing else is touched', function () {
    expect(Storage::disk('local')->exists($this->lost))->toBeFalse();
    Faults::arm('recovery.cutover.between');

    BackupWorld::runRecovery($this->accepted);

    // The journal added the lost file, the failure removed exactly that one again; the snapshot (every file with its hash) is equal.
    expectLiveUntouched();
    expect(Storage::disk('local')->exists($this->lost))->toBeFalse();
})->group('T-BAK-05');

test('T-BAK-05 a second rename that fails is undone with retries and the previous database is back, honestly reported', function () {
    Faults::arm('recovery.cutover.between');
    // The first attempt to put the names back fails too; the retry succeeds.
    $attempts = 0;
    Faults::arm('recovery.undo.attempt', function () use (&$attempts) {
        $attempts++;
        throw new RuntimeException('first undo attempt fails');
    });

    $exit = BackupWorld::runRecovery($this->accepted);
    $state = RecoveryControl::find($this->accepted['id'])->state();

    expect($exit)->toBe(1)->and($state['status'])->toBe('rolled_back')->and($state['error']['code'])->toBe('CUTOVER_FAILED')
        ->and($state['cutover'])->toBe('undone')->and($attempts)->toBe(1);
    expectLiveUntouched();
})->group('T-BAK-05');

test('T-BAK-05 when the names cannot be put back the recovery says so, keeps everything and the application stays in maintenance', function () {
    Faults::arm('recovery.cutover.between');
    $fail = function () use (&$fail) {
        Faults::arm('recovery.undo.attempt', $fail);   // every attempt fails
        throw new RuntimeException('the rename keeps failing');
    };
    Faults::arm('recovery.undo.attempt', $fail);

    $exit = BackupWorld::runRecovery($this->accepted);
    Faults::reset();
    Database::pin(true);   // (the live name does not exist now, so the disposable check of the stand-in login cannot be asked)
    $state = RecoveryControl::find($this->accepted['id'])->state();

    // Honest status: needs attention, with the names as they are (the old database under its pre-restore name), nothing dropped.
    $names = $state['names'];
    $databases = new RecoveryDatabases;
    expect($exit)->toBe(1)->and($state['status'])->toBe('attention')->and($state['error']['code'])->toBe('RECOVERY_ATTENTION')
        ->and($databases->exists($names['pre_restore']))->toBeTrue()->and($databases->exists($names['restore']))->toBeTrue()
        ->and($databases->exists($names['live']))->toBeFalse()
        ->and(Recoveries::maintenance())->not->toBeNull()
        ->and(OperationsLock::held())->toBeFalse()
        ->and(array_column(Recoveries::open(), 'id'))->toBe([$this->accepted['id']]);
    // The previous database still holds all the data of before.
    $previous = RecoveryDatabases::connectionTo($names['pre_restore']);
    $allowed = $databases->exists($names['pre_restore']);
    expect($allowed)->toBeTrue();
    $databases->allowConnections($names['pre_restore'], true);
    expect((int) $previous->table('documents')->count())->toBe((int) $this->before['rows']['documents']);

    // The operator puts the names back by hand (the runbook) and closes the recovery; nothing is deleted by closing it.
    DB::purge('restore_check');
    $databases->rename($names['pre_restore'], $names['live']);
    $databases->allowConnections($names['live'], true);
    Database::pin(false);
    DB::purge();
    expect(test()->artisan('recovery:close', ['id' => $this->accepted['id'], '--acknowledge' => true])->assertExitCode(0))->not->toBeNull();
    expect(Recoveries::maintenance())->toBeNull()->and(Recoveries::open())->toBe([])
        ->and($databases->exists($names['restore']))->toBeTrue();
})->group('T-BAK-05');

test('T-BAK-05 a restored copy that fails its checks is never switched in: the generation marker, the row counts', function () {
    // The copy loses its generation marker after it was restored: the switch is made, the check after it finds the wrong
    // generation and the names are put back.
    Faults::arm('recovery.restore_db.done', function () {
        $names = RecoveryDatabases::restoreName(RecoveryControl::all()[0]['id']);
        (new RecoveryDatabases)->setComment($names, 'something else');
    });
    $exit = BackupWorld::runRecovery($this->accepted);
    $state = RecoveryControl::find($this->accepted['id'])->state();
    expect($exit)->toBe(1)->and($state['status'])->toBe('rolled_back')->and($state['error']['code'])->toBe('VERIFY_FAILED')
        ->and($state['error']['detail'])->toContain('generation marker');
    expectLiveUntouched();
})->group('T-BAK-05');

test('T-BAK-05 a copy whose rows do not match the package is refused before anything is switched', function () {
    // An extra row in the isolated copy: the row counts of the package are the reference.
    Faults::arm('recovery.restore_files.done', function () {
        $restore = RecoveryDatabases::connectionTo(RecoveryDatabases::restoreName(RecoveryControl::all()[0]['id']), 'tamper');
        $restore->table('system_runs')->insert(['task' => 'backup', 'ok' => true]);
    });
    $exit = BackupWorld::runRecovery($this->accepted);
    $state = RecoveryControl::find($this->accepted['id'])->state();

    expect($exit)->toBe(1)->and($state['status'])->toBe('failed')->and($state['error']['code'])->toBe('VALIDATION_FAILED')
        ->and($state['error']['detail'])->toContain('system_runs');
    expectLiveUntouched();
})->group('T-BAK-05');

test('T-BAK-05 a phase that runs over its time limit stops the recovery before the next phase', function () {
    config(['ops.backups.step_seconds.restore_files' => 0.00001]);

    $exit = BackupWorld::runRecovery($this->accepted);
    $state = RecoveryControl::find($this->accepted['id'])->state();

    expect($exit)->toBe(1)->and($state['status'])->toBe('failed')->and($state['error']['code'])->toBe('STEP_TIMEOUT')
        ->and($state['error']['detail'])->toContain('restore_files');
    expectLiveUntouched();
})->group('T-BAK-05');

test('T-BAK-05 not enough free space refuses the recovery before maintenance, naming the space needed', function () {
    Volume::fake(free: 1000);

    $exit = BackupWorld::runRecovery($this->accepted);
    $state = RecoveryControl::find($this->accepted['id'])->state();
    Volume::fake(null);

    expect($exit)->toBe(1)->and($state['status'])->toBe('failed')->and($state['error']['code'])->toBe('DISK_SPACE')
        ->and($state['error']['phase'])->toBe('preflight')
        ->and(array_column($state['steps'], 'phase'))->toBe(['preflight']);
    expectLiveUntouched();
})->group('T-BAK-05');

test('T-BAK-05 runtime sessions still writing are drained: their open work is ended, never half applied', function () {
    config(['ops.backups.step_seconds.drain' => 8]);
    // Another session of the application's login is in the middle of a transaction on the live database.
    config(['database.connections.writer' => config('database.connections.'.config('database.default'))]);
    $writer = DB::connection('writer');
    $writer->beginTransaction();
    $writer->table('system_runs')->insert(['task' => 'prune', 'ok' => true, 'message' => 'written during the recovery']);

    $exit = BackupWorld::runRecovery($this->accepted);
    DB::purge('writer');
    $state = RecoveryControl::find($this->accepted['id'])->state();

    expect(json_encode($state['error'] ?? null))->toBe('null');
    expect($exit)->toBe(0)->and($state['status'])->toBe('awaiting_close');
    // The previous database (kept) never saw that uncommitted row: the session was ended, its transaction rolled back.
    $previous = RecoveryDatabases::connectionTo($state['names']['pre_restore']);
    expect($previous->table('system_runs')->where('message', 'written during the recovery')->count())->toBe(0);
})->group('T-BAK-05');

/**
 * A login of the application that is not a superuser, as in production (database/sql/roles.sql): it reaches the live
 * database through the CONNECT that PUBLIC holds on a scratch database, and writes through a table grant to PUBLIC, so the
 * role owns nothing and can be dropped. Returns the connection name. Synthetic, scratch databases only.
 */
function lateWriter(): string
{
    $role = 'lj_probe_'.getmypid();
    BackupWorld::admin("drop role if exists {$role}");
    BackupWorld::admin("create role {$role} login password 'probe-synthetic-only' nosuperuser");
    DB::statement('grant select, insert on system_runs to public');
    DB::statement('grant usage, select on all sequences in schema public to public');
    config(['database.connections.late' => [...config('database.connections.'.config('database.default')), 'username' => $role, 'password' => 'probe-synthetic-only']]);
    test()->probeRole = $role;

    return 'late';
}

test('T-BAK-05 the drain fences the live database: a session that was idle at the drain cannot write afterwards', function () {
    $late = DB::connection(lateWriter());
    // A request that passed the maintenance check before it began: connected, between two queries, no open transaction.
    expect($late->scalar('select count(*) from system_runs'))->toBeInt();
    $outcome = null;
    // After the safety package was made, that request tries to save. Before the fence this write was committed to the live
    // database and acknowledged, yet missing from the safety package and from the restored database.
    Faults::arm('recovery.restore_db', function () use ($late, &$outcome) {
        try {
            $late->table('system_runs')->insert(['task' => 'prune', 'ok' => true, 'message' => 'late write after the drain']);
            $outcome = 'written';
        } catch (Throwable) {
            $outcome = 'refused';
        }
    });

    $exit = BackupWorld::runRecovery($this->accepted);
    DB::purge('late');
    $state = RecoveryControl::find($this->accepted['id'])->state();

    expect($exit)->toBe(0)->and($state['status'])->toBe('awaiting_close')->and($outcome)->toBe('refused');
    $previous = RecoveryDatabases::connectionTo($state['names']['pre_restore']);
    expect($previous->table('system_runs')->where('message', 'late write after the drain')->count())->toBe(0)
        ->and(DB::table('system_runs')->where('message', 'late write after the drain')->count())->toBe(0);
    // The restored database is open to the application again.
    expect(DB::connection('late')->scalar('select 1'))->toBe(1);
    DB::purge('late');
})->group('T-BAK-05');

test('T-BAK-05 a recovery that fails after the drain gives the live database its connections back exactly as they were', function () {
    lateWriter();
    $acl = fn () => array_map(fn ($r) => $r->holder, DB::select("select distinct case when a.grantee = 0 then 'PUBLIC' else r.rolname end as holder
        from pg_database d cross join lateral aclexplode(coalesce(d.datacl, acldefault('d', d.datdba))) a left join pg_roles r on r.oid = a.grantee
        where d.datname = current_database() and a.privilege_type = 'CONNECT' order by 1"));
    $before = $acl();
    Faults::arm('recovery.restore_db', fn () => throw new RuntimeException('restore failed on purpose'));

    BackupWorld::runRecovery($this->accepted);
    $state = RecoveryControl::find($this->accepted['id'])->state();

    expect($state['status'])->toBe('failed')->and($acl())->toBe($before)
        ->and(DB::connection('late')->table('system_runs')->insert(['task' => 'prune', 'ok' => true, 'message' => 'after the failed recovery']))->toBeTrue();
    DB::purge('late');
})->group('T-BAK-05');

test('T-BAK-05 a crash right after the fence is rolled back on the next start with the connections given back', function () {
    lateWriter();
    crashRecoveryAt('recovery.fenced');
    expect(fn () => DB::connection('late')->scalar('select 1'))->toThrow(QueryException::class, 'CONNECT privilege');
    DB::purge('late');

    app(RecoveryRunner::class)->resume($this->accepted['id']);

    expect(RecoveryControl::find($this->accepted['id'])->state()['status'])->toBe('failed')
        ->and(DB::connection('late')->scalar('select 1'))->toBe(1);
    DB::purge('late');
    expectLiveUntouched();
})->group('T-BAK-05');

/** Runs the recovery as a process that dies at `$point`: the state is left as a crash leaves it, the locks are given back. */
function crashRecoveryAt(string $point, ?Closure $before = null): void
{
    Faults::arm($point, function () use ($point, $before) {
        $before && $before();
        throw new SimulatedCrash("process died at {$point}");
    });
    $thrown = null;
    try {
        app(RecoveryRunner::class)->run(test()->accepted['id'], test()->accepted['request_id']);
    } catch (SimulatedCrash $e) {
        $thrown = $e;
    }
    expect($thrown)->toBeInstanceOf(SimulatedCrash::class)
        ->and(RecoveryControl::find(test()->accepted['id'])->state()['status'])->toBe('running')
        ->and(OperationsLock::held())->toBeFalse();
}

test('T-BAK-05 after a crash before the cutover the next start rolls the recovery back and the live system is untouched', function (string $point) {
    crashRecoveryAt($point, $point === 'recovery.files.batch' ? function () {
        // The process died after linking the lost file but before the journal said so.
        $id = test()->accepted['id'];
        $source = Volume::filesRoot().'/restore/'.$id.'/'.test()->lost;
        $target = Volume::filesRoot().'/'.test()->lost;
        Storage::disk('local')->makeDirectory(dirname(test()->lost));
        link($source, $target);
    } : null);

    app(RecoveryRunner::class)->resume($this->accepted['id']);

    $state = RecoveryControl::find($this->accepted['id'])->state();
    expect($state['status'])->toBeIn(['failed', 'rolled_back'])->and($state['error']['code'])->toBe('RECOVERY_INTERRUPTED');
    expectLiveUntouched();
    expect($this->world->snapshot()['databases'])->toBe([$this->world->database])
        ->and(Storage::disk('local')->exists($this->lost))->toBeFalse();
})->with([
    'during the restore' => ['recovery.restore_db.done'],
    'adding files' => ['recovery.files.batch'],
    'cutover started' => ['recovery.cutover.start'],
    'before the first rename' => ['recovery.cutover.before_rename_1'],
])->group('T-BAK-05');

test('T-BAK-05 after a crash during or after the cutover the next start rolls the recovery forward', function (string $point) {
    crashRecoveryAt($point);

    app(RecoveryRunner::class)->resume($this->accepted['id']);

    $state = RecoveryControl::find($this->accepted['id'])->state();
    expect(json_encode($state['error'] ?? null))->toBe('null');
    expect($state['status'])->toBe('awaiting_close')->and($state['cutover'])->toBe('switched');
    // The restored database is live (the package's one document), the previous one is kept whole under its pre-restore name.
    expect((int) DB::table('documents')->count())->toBe(1)
        ->and((new RecoveryDatabases)->exists($state['names']['pre_restore']))->toBeTrue()
        ->and((new RecoveryDatabases)->exists($state['names']['restore']))->toBeFalse()
        ->and(Recoveries::maintenance())->toBeNull()
        ->and(OperationsLock::held())->toBeFalse()
        ->and(DB::table('ops_requests')->where('status', 'running')->count())->toBe(0)
        // The lost file was added back, the numbering guard raised to what the live system had issued.
        ->and(Storage::disk('local')->exists($this->lost))->toBeTrue()
        ->and(BackupWorld::guard())->toBe(2);
    // The previous database still holds what the live system had when the recovery began.
    $previous = RecoveryDatabases::connectionTo($state['names']['pre_restore']);
    expect((int) $previous->table('documents')->count())->toBe((int) $this->before['rows']['documents']);
})->with([
    'between the renames' => ['recovery.cutover.between'],
    'after the second rename' => ['recovery.cutover.after_rename_2'],
    'guard applied' => ['recovery.guard.applied'],
    'verified' => ['recovery.verify.done'],
    'finishing' => ['recovery.finish'],
])->group('T-BAK-05');

test('T-BAK-05 a restart that finds a recovery nobody is running changes nothing else: finished and queued ones are left alone', function () {
    // Queued: resume does not start it (ops:request does). Finished: resume does not touch it.
    app(RecoveryRunner::class)->resume($this->accepted['id']);
    expect(RecoveryControl::find($this->accepted['id'])->state()['status'])->toBe('queued');

    expect(BackupWorld::runRecovery($this->accepted))->toBe(0);
    $finished = RecoveryControl::find($this->accepted['id'])->state();
    app(RecoveryRunner::class)->resume($this->accepted['id']);
    expect(RecoveryControl::find($this->accepted['id'])->state()['status'])->toBe('awaiting_close')
        ->and(RecoveryControl::find($this->accepted['id'])->state()['finished_at'])->toBe($finished['finished_at']);
})->group('T-BAK-05');

test('T-BAK-05 an unreadable control file counts as a recovery that needs attention, never as nothing', function () {
    file_put_contents(RecoveryControl::directory($this->accepted['id']).'/state.json', '{ not json');

    $state = RecoveryControl::find($this->accepted['id'])->state();
    expect($state['status'])->toBe('attention')->and($state['error']['code'])->toBe('RECOVERY_ATTENTION')
        ->and(array_column(Recoveries::open(), 'id'))->toBe([$this->accepted['id']]);
})->group('T-BAK-05');
