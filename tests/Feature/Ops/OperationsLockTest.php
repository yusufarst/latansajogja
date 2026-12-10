<?php

use App\Ops\OperationsBusy;
use App\Ops\OperationsLock;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| The operations lock (docs/10-DATA-PROTECTION.md §10): an exclusive flock on the configured file, a PostgreSQL advisory
| lock and a `running` row of ops_requests, all refused without waiting, so a second request answers *Proses lain sedang
| berjalan*. It guards app:migrate (T-DP-03), prune and the deployment lock `ops:lock`. The lock file is a temp path of
| the test process (tests/TestCase.php), never a host path.
*/

afterEach(function () {
    // A failed test must not leave the process-wide guard set for the next one.
    (new ReflectionProperty(OperationsLock::class, 'heldBy'))->setValue(null, null);
    DB::select('select pg_advisory_unlock_all()');
});

/** Takes the advisory lock of the operations lock on a second connection, as another container would. */
function opsOtherSessionHolds(): void
{
    config(['database.connections.ops_other' => config('database.connections.pgsql')]);
    DB::connection('ops_other')->select('select pg_advisory_lock(hashtextextended(?, 0))', [config('ops.advisory_key')]);
}

function opsOtherSessionLetsGo(): void
{
    DB::connection('ops_other')->select('select pg_advisory_unlock_all()');
    DB::disconnect('ops_other');
}

test('T-DP-03 the lock records a running row and ends it done; a later request gets the lock again', function () {
    $lease = app(OperationsLock::class)->acquire('migrate', ['release' => 'abc']);

    expect(OperationsLock::held())->toBeTrue()
        ->and(DB::table('ops_requests')->where('status', 'running')->value('kind'))->toBe('migrate')
        ->and(DB::table('ops_requests')->where('id', $lease->requestId)->value('release'))->toBe('abc');

    $lease->release(true, 'finished');
    $lease->release(false, 'a second release changes nothing');

    expect(OperationsLock::held())->toBeFalse();
    $row = DB::table('ops_requests')->where('id', $lease->requestId)->first();
    expect($row->status)->toBe('done')->and($row->message)->toBe('finished')->and($row->finished_at)->not->toBeNull();

    app(OperationsLock::class)->acquire('prune')->release();
    expect(DB::table('ops_requests')->where('status', 'running')->count())->toBe(0)
        ->and(DB::table('ops_requests')->count())->toBe(2);
})->group('T-DP-03');

test('T-DP-03 a second request in the same process is refused with Proses lain sedang berjalan', function () {
    $lease = app(OperationsLock::class)->acquire('backup');

    try {
        expect(fn () => app(OperationsLock::class)->acquire('migrate'))
            ->toThrow(OperationsBusy::class, 'Proses lain sedang berjalan.');
    } finally {
        $lease->release();
    }
    // The refused request left no row behind.
    expect(DB::table('ops_requests')->pluck('kind')->all())->toBe(['backup']);
})->group('T-DP-03');

test('T-DP-03 a lock file held by another process or by the sibling app refuses the request, and nothing else is taken', function () {
    $other = fopen(config('ops.lock_file'), 'c');
    expect(flock($other, LOCK_EX | LOCK_NB))->toBeTrue();

    try {
        try {
            app(OperationsLock::class)->acquire('migrate');
            $this->fail('the request should have been refused');
        } catch (OperationsBusy $e) {
            expect($e->layer)->toBe('file')->and($e->getMessage())->toBe('Proses lain sedang berjalan.');
        }
        expect(OperationsLock::held())->toBeFalse()->and(DB::table('ops_requests')->count())->toBe(0);
    } finally {
        flock($other, LOCK_UN);
        fclose($other);
    }

    // Once released, the next request is served.
    app(OperationsLock::class)->acquire('migrate')->release();
    expect(DB::table('ops_requests')->count())->toBe(1);
})->group('T-DP-03');

test('T-DP-03 an advisory lock held by another database session refuses the request and gives the file lock back', function () {
    opsOtherSessionHolds();

    try {
        try {
            app(OperationsLock::class)->acquire('migrate');
            $this->fail('the request should have been refused');
        } catch (OperationsBusy $e) {
            expect($e->layer)->toBe('database');
        }
        // The file lock the refused request took was given back.
        $probe = fopen(config('ops.lock_file'), 'c');
        expect(flock($probe, LOCK_EX | LOCK_NB))->toBeTrue();
        flock($probe, LOCK_UN);
        fclose($probe);
    } finally {
        opsOtherSessionLetsGo();
    }

    app(OperationsLock::class)->acquire('migrate')->release();
})->group('T-DP-03');

test('T-DP-03 only one running request can exist, and a row left by a dead process is closed as failed', function () {
    $insert = fn (string $kind) => DB::table('ops_requests')->insert(['kind' => $kind, 'status' => 'running', 'started_at' => now()]);
    $insert('backup');

    // The database refuses a second running row on its own.
    expect(fn () => DB::transaction(fn () => $insert('restore')))->toThrow(QueryException::class);

    // The advisory lock is free, so the running row belongs to a process that died: it is closed and the request goes on.
    $lease = app(OperationsLock::class)->acquire('migrate');
    $stale = DB::table('ops_requests')->where('kind', 'backup')->first();
    expect($stale->status)->toBe('failed')->and($stale->message)->toContain('Terhenti')
        ->and(DB::table('ops_requests')->where('status', 'running')->pluck('kind')->all())->toBe(['migrate']);
    $lease->release();
})->group('T-DP-03');

test('T-DP-03 run() ends the request failed and rethrows when the work throws', function () {
    expect(fn () => app(OperationsLock::class)->run('prune', fn () => throw new LogicException('boom')))->toThrow(LogicException::class, 'boom');

    $row = DB::table('ops_requests')->sole();
    expect($row->status)->toBe('failed')->and($row->message)->toBe('LogicException')->and(OperationsLock::held())->toBeFalse();

    expect(app(OperationsLock::class)->run('prune', fn () => 'result'))->toBe('result')
        ->and(DB::table('ops_requests')->orderByDesc('id')->value('status'))->toBe('done');
})->group('T-DP-03');

test('T-DP-03 before ops_requests exists (the migration that creates the schema) the file and database locks carry the exclusion', function () {
    Schema::drop('ops_requests');

    $lease = app(OperationsLock::class)->acquire('migrate');
    expect($lease->requestId)->toBeNull()->and($lease->stillRunning())->toBeTrue()
        ->and(fn () => app(OperationsLock::class)->acquire('prune'))->toThrow(OperationsBusy::class);
    $lease->release();
})->group('T-DP-03');

test('T-DP-03 ops:lock holds the deployment lock, answers LOCK_BUSY (75) while another job holds it and FREE or HELD on --status', function () {
    config(['ops.container' => true]);

    $this->artisan('ops:lock', ['--status' => true])->expectsOutput('FREE')->assertExitCode(0);

    $lease = app(OperationsLock::class)->acquire('backup');
    $this->artisan('ops:lock', ['--status' => true])->expectsOutputToContain('HELD kind=backup')->assertExitCode(75);
    $this->artisan('ops:lock', ['--ttl' => 5])->expectsOutputToContain('LOCK_BUSY Proses lain sedang berjalan.')->assertExitCode(75);
    $lease->release();

    // Free again: it takes the lock as `deploy`, holds it for the time to live and gives it back.
    $this->artisan('ops:lock', ['--ttl' => 1])
        ->expectsOutputToContain('LOCK_ACQUIRED')
        ->expectsOutputToContain('LOCK_RELEASED ttl')
        ->assertExitCode(0);
    $row = DB::table('ops_requests')->where('kind', 'deploy')->sole();
    expect($row->status)->toBe('done')->and($row->expires_at)->not->toBeNull();
})->group('T-DP-03');

test('T-DP-03 ops:lock --release ends a held deployment lock but never a backup, migration or recovery', function () {
    config(['ops.container' => true]);
    DB::table('ops_requests')->insert(['kind' => 'deploy', 'status' => 'running', 'started_at' => now()]);

    $this->artisan('ops:lock', ['--release' => true])->expectsOutput('RELEASED 1')->assertExitCode(0);
    expect(DB::table('ops_requests')->where('kind', 'deploy')->value('status'))->toBe('done');

    DB::table('ops_requests')->insert(['kind' => 'migrate', 'status' => 'running', 'started_at' => now()]);
    $this->artisan('ops:lock', ['--release' => true])->expectsOutput('RELEASED 0')->assertExitCode(0);
    expect(DB::table('ops_requests')->where('kind', 'migrate')->value('status'))->toBe('running');
})->group('T-DP-03');

test('T-DP-03 ops:lock and ops:work refuse outside the ops container', function () {
    expect(config('ops.container'))->toBeFalse();

    $this->artisan('ops:lock')->expectsOutputToContain('runs only in the ops container')->assertExitCode(1);
    $this->artisan('ops:work', ['--once' => true])->expectsOutputToContain('runs only in the ops container')->assertExitCode(1);
    expect(DB::table('ops_requests')->count())->toBe(0);
})->group('T-DP-03');
