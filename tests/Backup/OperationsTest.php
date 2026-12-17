<?php

use App\Backup\BackupService;
use App\Backup\OpsQueue;
use App\Backup\Refusal;
use App\Backup\Volume;
use App\Models\BackupPackage;
use App\Ops\OperationsBusy;
use App\Ops\OperationsLock;
use App\Ops\SystemRuns;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\BackupFixtures;
use Tests\Support\BackupWorld;

/*
| T-BAK-06: one backup, restore or migration at a time. A second request is refused with *Proses lain sedang berjalan* and
| starts nothing; the lock is also held against a job of the sibling app (a process holding the shared lock file) until it is
| released; the owner's requests are queued one at a time, repeated with the same client_uuid they return the first, and
| a request nobody picked up expires.
*/

beforeEach(function () {
    $this->world = BackupWorld::start();
    $this->data = BackupWorld::seedBusiness($this);
    $this->world->recipient();
    config(['ops.lock_file' => sys_get_temp_dir().'/lj-lock-'.$this->world->database]);
    $this->holder = null;
});

afterEach(function () {
    CarbonImmutable::setTestNow();
    (new ReflectionProperty(OperationsLock::class, 'heldBy'))->setValue(null, null);
    DB::select('select pg_advisory_unlock_all()');
    if (is_array($this->holder)) {
        // Stop the process this test started, by its id.
        proc_terminate($this->holder['process'], 9);
        proc_close($this->holder['process']);
    }
    @unlink(config('ops.lock_file'));
    $this->world->stop();
});

/** A separate process that holds the shared lock file, like the ops worker of the sibling app (one process, so stopping it by its id frees the lock). */
function holdLockFileInAnotherProcess(): void
{
    $script = '$f = fopen($argv[1], "c"); if (! flock($f, LOCK_EX | LOCK_NB)) { exit(3); } fwrite(STDOUT, "held\\n"); fflush(STDOUT); sleep(60);';
    $process = proc_open([PHP_BINARY, '-r', $script, '--', config('ops.lock_file')], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
    test()->holder = ['process' => $process];
    // It says so when it holds the lock.
    stream_set_timeout($pipes[1], 10);
    if (trim((string) fgets($pipes[1])) !== 'held') {
        throw new RuntimeException('The helper process did not take the lock file.');
    }
}

test('T-BAK-06 a backup requested while another job holds the lock is refused with Proses lain sedang berjalan and makes nothing', function () {
    $lease = app(OperationsLock::class)->acquire('migrate');
    try {
        expect(fn () => app(BackupService::class)->run('manual', $this->data['owner']->id))
            ->toThrow(OperationsBusy::class, 'Proses lain sedang berjalan.');
    } finally {
        $lease->release();
    }
    expect(BackupPackage::query()->count())->toBe(0)->and(glob(Volume::packages().'/*'))->toBe([]);

    // Free again: the same request is served, and the lock row ends done.
    $package = app(BackupService::class)->run('manual', $this->data['owner']->id);
    expect($package->state)->toBe('verified')
        ->and(DB::table('ops_requests')->where('kind', 'backup')->orderByDesc('id')->value('status'))->toBe('done')
        ->and(DB::table('ops_requests')->where('status', 'running')->count())->toBe(0)
        ->and(OperationsLock::held())->toBeFalse();
})->group('T-BAK-06');

test('T-BAK-06 a process of the sibling app holding the shared lock file blocks the backup until it lets go', function () {
    holdLockFileInAnotherProcess();

    $busy = null;
    try {
        app(BackupService::class)->run('manual');
    } catch (OperationsBusy $e) {
        $busy = $e;
    }
    expect($busy)->not->toBeNull()->and($busy->layer)->toBe('file')->and($busy->getMessage())->toBe('Proses lain sedang berjalan.')
        ->and(BackupPackage::query()->count())->toBe(0)->and(DB::table('ops_requests')->count())->toBe(0);

    // Stop the helper by its id; the lock goes with the process.
    proc_terminate($this->holder['process'], 9);
    proc_close($this->holder['process']);
    $this->holder = null;

    expect(app(BackupService::class)->run('manual')->state)->toBe('verified');
})->group('T-BAK-06');

test('T-BAK-06 the owner\'s requests are queued one at a time; the same client_uuid returns the first; an unclaimed one expires', function () {
    $uuid = (string) Str::uuid();
    $first = OpsQueue::enqueue('backup', ['kind' => 'manual'], $this->data['owner']->id, $uuid);
    expect($first->repeated)->toBeFalse()->and($first->status)->toBe('queued');

    // The same request again (a double click, a retry after a lost response): the first one comes back, nothing is added.
    $again = OpsQueue::enqueue('backup', ['kind' => 'manual'], $this->data['owner']->id, $uuid);
    expect($again->repeated)->toBeTrue()->and($again->id)->toBe($first->id)->and(DB::table('ops_requests')->count())->toBe(1);

    // A different request while one waits is refused with the contract code.
    try {
        OpsQueue::enqueue('backup', ['kind' => 'manual'], $this->data['owner']->id, (string) Str::uuid());
        $this->fail('expected OPS_BUSY');
    } catch (Refusal $e) {
        expect($e->code())->toBe('OPS_BUSY')->and($e->userMessage())->toBe('Proses lain sedang berjalan.');
    }

    // The database itself allows one queued row: a second direct insert violates the partial unique index.
    expect(fn () => DB::table('ops_requests')->insert(['kind' => 'backup', 'status' => 'queued', 'payload' => '{}']))->toThrow(UniqueConstraintViolationException::class);

    // A request nobody picked up in 10 minutes is closed as not started, and a new one is accepted.
    $this->travel(11)->minutes();
    $next = OpsQueue::enqueue('backup', ['kind' => 'manual'], $this->data['owner']->id, (string) Str::uuid());
    expect($next->id)->not->toBe($first->id)
        ->and(DB::table('ops_requests')->where('id', $first->id)->value('status'))->toBe('failed')
        ->and(DB::table('ops_requests')->where('id', $first->id)->value('message'))->toContain('Tidak dijalankan');
})->group('T-BAK-06');

test('T-BAK-06 ops:request carries out a queued backup under the lock and ends the request done; a busy lock fails it honestly', function () {
    $request = OpsQueue::enqueue('backup', ['kind' => 'manual'], $this->data['owner']->id, (string) Str::uuid());

    // The lock is held elsewhere: the request ends failed with the busy message, and a failed run is recorded; no package.
    $lease = app(OperationsLock::class)->acquire('migrate');
    // (the same process cannot take it twice, so the command is told so by the in-process refusal)
    $exit = Artisan::call('ops:request', ['id' => $request->id]);
    $lease->release();
    $row = DB::table('ops_requests')->where('id', $request->id)->first();
    expect($exit)->toBe(75)->and($row->status)->toBe('failed')->and($row->message)->toBe('Proses lain sedang berjalan.')
        ->and(BackupPackage::query()->count())->toBe(0)
        ->and(DB::table('system_runs')->where('task', 'backup')->where('ok', false)->count())->toBe(1);

    // A fresh request while the lock is free: done, with the package named in the row, progress cleared.
    $request = OpsQueue::enqueue('backup', ['kind' => 'manual'], $this->data['owner']->id, (string) Str::uuid());
    $exit = Artisan::call('ops:request', ['id' => $request->id]);
    $row = DB::table('ops_requests')->where('id', $request->id)->first();
    $package = BackupPackage::query()->firstOrFail();
    expect($exit)->toBe(0)->and($row->status)->toBe('done')->and($row->message)->toBe($package->file_name)
        ->and($package->state)->toBe('verified')->and($package->created_by)->toBe($this->data['owner']->id);

    // A request that is not queued any more is left alone (a repeated start of the same id does nothing).
    expect(Artisan::call('ops:request', ['id' => $request->id]))->toBe(0)->and(BackupPackage::query()->count())->toBe(1);
})->group('T-BAK-06');

test('T-BAK-06 ops:request and backup:run refuse outside the ops container', function () {
    config(['ops.container' => false]);
    $request = OpsQueue::enqueue('backup', ['kind' => 'manual'], $this->data['owner']->id, (string) Str::uuid());

    expect(Artisan::call('ops:request', ['id' => $request->id]))->toBe(1)
        ->and(Artisan::output())->toContain('Refused: ops:request runs only in the ops container')
        ->and(Artisan::call('backup:run'))->toBe(1)
        ->and(Artisan::output())->toContain('Refused: backup:run runs only in the ops container')
        ->and(BackupPackage::query()->count())->toBe(0)
        ->and(DB::table('ops_requests')->where('id', $request->id)->value('status'))->toBe('queued');
})->group('T-BAK-06');

test('T-BAK-06 the scheduled backup records a busy lock and a missing key in system_runs; the retry only runs when today\'s backup is missing', function () {
    // The 02:30 run while a migration runs: it exits 75 and records backup_skipped (not a failed backup), nothing is made.
    $lease = app(OperationsLock::class)->acquire('migrate');
    $exit = Artisan::call('backup:run', ['--scheduled' => true]);
    $lease->release();
    expect($exit)->toBe(75)->and(BackupPackage::query()->count())->toBe(0)
        ->and(DB::table('system_runs')->where('task', SystemRuns::BACKUP_SKIPPED)->latest('id')->value('ok'))->toBeFalse()
        ->and(DB::table('system_runs')->where('task', SystemRuns::BACKUP)->count())->toBe(0);

    // The retry at 03:30 makes it, and the one at 05:30 finds today's package and does nothing more.
    expect(Artisan::call('backup:run', ['--scheduled' => true, '--if-missing' => true]))->toBe(0)->and(BackupPackage::query()->count())->toBe(1);
    expect(Artisan::call('backup:run', ['--scheduled' => true, '--if-missing' => true]))->toBe(0)->and(BackupPackage::query()->count())->toBe(1)
        ->and(Artisan::output())->toContain("Today's backup exists");

    // With no recovery key the scheduled run fails loudly in Indonesian, and leaves no package.
    DB::table('backup_recipients')->delete();
    expect(Artisan::call('backup:run', ['--scheduled' => true]))->toBe(1)->and(Artisan::output())->toContain('Belum ada kunci pemulihan')
        ->and(BackupPackage::query()->count())->toBe(1)
        ->and(DB::table('system_runs')->where('task', 'backup')->latest('id')->first()->ok)->toBeFalse();
})->group('T-BAK-06');

test('T-BAK-06 the retry counts a run since the latest 02:00 WIB, also between midnight and 02:00', function () {
    // 01:30 WIB on the 11th: the 02:30 run of the 10th is still "today's", so the retry does nothing.
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-11 01:30', 'Asia/Jakarta'));
    SystemRuns::record(SystemRuns::BACKUP, true);
    expect(Artisan::call('backup:run', ['--scheduled' => true, '--if-missing' => true]))->toBe(0)
        ->and(Artisan::output())->toContain("Today's backup exists")
        ->and(BackupPackage::query()->count())->toBe(0);

    // 02:10 WIB: a new day began at 02:00 and the run of 01:30 does not count, so the retry goes on (it stops at the missing key).
    DB::table('backup_recipients')->delete();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-11 02:10', 'Asia/Jakarta'));
    expect(Artisan::call('backup:run', ['--scheduled' => true, '--if-missing' => true]))->toBe(1)
        ->and(Artisan::output())->toContain('Belum ada kunci pemulihan')
        ->and(BackupPackage::query()->count())->toBe(0);
})->group('T-BAK-06');

test('T-BAK-06 scheduled backup while a recovery is awaiting close records backup_skipped with the deferral notice', function () {
    BackupFixtures::recovery('20260602020000', 'awaiting_close');

    expect(Artisan::call('backup:run', ['--scheduled' => true]))->toBe(0)
        ->and(Artisan::output())->toContain('Pemulihan menunggu penutupan: backup terjadwal ditangguhkan')
        ->and(BackupPackage::query()->count())->toBe(0)
        ->and(DB::table('system_runs')->where('task', SystemRuns::BACKUP)->count())->toBe(0);

    $skipped = DB::table('system_runs')->where('task', SystemRuns::BACKUP_SKIPPED)->sole();
    expect($skipped->ok)->toBeTrue()
        ->and($skipped->message)->toContain('Pemulihan menunggu penutupan: backup terjadwal ditangguhkan');
})->group('T-BAK-06');
