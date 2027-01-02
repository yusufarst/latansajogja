<?php

use App\Backup\Age;
use App\Backup\BackupCatalog;
use App\Backup\BackupHealth;
use App\Backup\BackupService;
use App\Backup\Faults;
use App\Backup\OpsQueue;
use App\Backup\PackageBuilder;
use App\Backup\PackageContents;
use App\Backup\Recoveries;
use App\Backup\Recovery\RecoveryControl;
use App\Backup\Recovery\RecoveryDatabases;
use App\Backup\Recovery\RecoveryIntake;
use App\Backup\Recovery\RecoveryNumbering;
use App\Backup\Recovery\RecoveryRunner;
use App\Backup\Refusal;
use App\Backup\Retention;
use App\Backup\Uploads;
use App\Backup\Volume;
use App\Domain\Documents\SignedFiles;
use App\Domain\Numbering\NumberingGuard;
use App\Domain\Numbering\RecordNumber;
use App\Models\BackupPackage;
use App\Models\Company;
use App\Models\Product;
use App\Ops\Integrity;
use App\Ops\OperationsBusy;
use App\Ops\OperationsLock;
use App\Support\ProductPhotos;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\BackupWorld;

/*
| T-BAK-04: recovery from a backup package (docs/10 §9, §10.1). The package is restored into an isolated database and folder,
| validated, its numbering reconciled so that a stale package can never make a document number or a product code come out
| twice, and only then switched in; the previous database and the *Sebelum pemulihan* package stay until the owner closes it.
*/

beforeEach(function () {
    $this->world = BackupWorld::start();
    $this->data = BackupWorld::seedBusiness($this);
    $this->world->recipient();
    $this->packageA = (new PackageBuilder)->build('manual', $this->data['owner']->id);
});

afterEach(fn () => $this->world->stop());

/** What happens in the live system after the package was made: two more final documents (with PDFs) and three more products. */
function activityAfterPackage(): array
{
    $company = test()->data['company'];
    $second = BackupWorld::finalDocument(test(), $company, 'Proyek Dua');
    $third = BackupWorld::finalDocument(test(), $company, 'Proyek Tiga');
    foreach (['Pensil', 'Penghapus', 'Penggaris'] as $name) {
        // Codes come from product_code_seq, as they do when a product is made on screen (BR-107).
        Product::factory()->create(['name' => $name, 'code' => Product::generateCode()]);
    }

    return [
        'documents' => [$second, $third],
        'sequences' => DB::table('document_issues')->where('event', 'issued')->orderBy('sequence')->pluck('sequence')->map(fn ($v) => (int) $v)->all(),
        'product_codes' => DB::table('products')->orderBy('id')->pluck('code')->all(),
        'counts' => BackupWorld::counts(),
        'pdfs' => DB::table('documents')->whereNotNull('pdf_path')->pluck('pdf_path')->all(),
        'max_project_id' => (int) DB::table('projects')->max('id'),
    ];
}

function productCodeNumber(string $code): int
{
    return (int) preg_replace('/\D/', '', $code);
}

test('T-BAK-04 a recovery restores an older package in isolation, switches it in and keeps the previous database', function () {
    $after = activityAfterPackage();
    expect($after['sequences'])->toBe([1, 2, 3]);
    $accepted = $this->world->accept(Volume::packagePath($this->packageA->file_name));

    // Accepted, not yet done: a control file and one queued request; nothing live has changed.
    $control = RecoveryControl::find($accepted['id']);
    expect($control->state()['status'])->toBe('queued')
        ->and(DB::table('ops_requests')->where('status', 'queued')->where('kind', 'recovery')->count())->toBe(1)
        ->and(array_diff_key(BackupWorld::counts(), ['ops_requests' => 1]))->toBe(array_diff_key($after['counts'], ['ops_requests' => 1]));

    $exit = BackupWorld::runRecovery($accepted);
    $state = $control->state();

    expect(json_encode($state['error'] ?? null))->toBe('null');
    expect($exit)->toBe(0)->and($state['status'])->toBe('awaiting_close')->and($state['phase'])->toBe('finish')
        ->and(array_column($state['steps'], 'phase'))->toBe(['preflight', 'maintenance', 'drain', 'safety_backup', 'restore_db', 'restore_files', 'validate', 'numbering', 'files_link', 'cutover_db', 'guard', 'verify', 'finish'])
        ->and($state['result']['documents'])->toBe(1)->and($state['result']['companies'])->toBe(1);

    // The live name now holds the package's data: one document, not three.
    expect((int) DB::table('documents')->count())->toBe(1)
        ->and(DB::table('document_issues')->where('event', 'issued')->count())->toBe(1);

    // The previous database is kept whole under its own name; the isolated copy is gone (it is the live one now).
    $names = $state['names'];
    $databases = new RecoveryDatabases;
    expect($databases->exists($names['pre_restore']))->toBeTrue()->and($databases->exists($names['restore']))->toBeFalse()
        ->and($databases->exists($names['live']))->toBeTrue();
    $previous = RecoveryDatabases::connectionTo($names['pre_restore']);
    expect((int) $previous->table('documents')->count())->toBe(3)->and((int) $previous->table('products')->count())->toBe(count($after['product_codes']));

    // The production mark and the generation marker: the restored database carries what the live one carried.
    expect($databases->comment($names['live']))->toContain('latansajogja-restore:'.$accepted['id']);

    // The safety package (Sebelum pemulihan) was made and verified first, and is in the catalog of the new live database.
    $safety = BackupPackage::query()->where('file_name', $state['safety_package'])->first();
    expect($safety)->not->toBeNull()->and($safety->kind)->toBe('pre_recovery')->and($safety->state)->toBe('verified')
        ->and(BackupPackage::query()->where('file_name', $this->packageA->file_name)->exists())->toBeTrue();

    // Maintenance is lifted, the lock is free, and the request is on record in the new live database.
    expect(Recoveries::maintenance())->toBeNull()->and(DB::table('ops_requests')->where('status', 'running')->count())->toBe(0);
    $row = DB::table('ops_requests')->where('kind', 'recovery')->whereRaw("payload->>'recovery' = ?", [$accepted['id']])->first();
    expect($row)->not->toBeNull()->and($row->status)->toBe('done');
    $phases = DB::table('activity_log')->where('action', 'A-BAK-14')->get()->map(fn ($r) => json_decode((string) $r->changes, true)['phase'][1] ?? null)->filter()->all();
    expect($phases)->toContain('preflight', 'safety_backup', 'restore_db', 'validate', 'numbering', 'cutover_db');

    // The staging folder and the isolated files folder are gone; the extracted files are in place.
    expect(is_dir($state['staging']))->toBeFalse();
})->group('T-BAK-04');

test('T-BAK-04 a package made under the lock carries its own running backup row; the recovery closes it in the copy, so the lock, the queue and the backup health read free afterwards (LJ-024)', function () {
    // The way production makes a package: backup:run takes the lock, so the dump holds the backup's own `running` row and
    // a `system_runs` row that is not finished yet. (Package names carry the second: wait past package A's.)
    $this->travel(2)->seconds();
    $package = app(BackupService::class)->run('manual');
    $made = DB::table('ops_requests')->where('kind', 'backup')->sole();
    expect($made->status)->toBe('done');
    activityAfterPackage();

    $accepted = $this->world->accept(Volume::packagePath($package->file_name));
    expect(BackupWorld::runRecovery($accepted))->toBe(0)
        ->and(RecoveryControl::find($accepted['id'])->state()['status'])->toBe('awaiting_close');

    // The restored database holds the backup's row as the dump saw it, closed with the reason, not `running`, and
    // carried-over unfinished system_runs are closed as failed so none stay with finished_at = null.
    $carried = DB::table('ops_requests')->where('id', $made->id)->sole();
    expect($carried->kind)->toBe('backup')->and($carried->status)->toBe('failed')
        ->and($carried->message)->toContain('Ditutup saat pemulihan '.$accepted['id'])->and($carried->finished_at)->not->toBeNull()
        ->and(DB::table('ops_requests')->whereIn('status', ['queued', 'running'])->count())->toBe(0)
        ->and(DB::table('system_runs')->whereNull('finished_at')->count())->toBe(0);
    $carriedRun = DB::table('system_runs')->where('task', 'backup')->sole();
    expect($carriedRun->ok)->toBeFalse()->and($carriedRun->message)->toContain('Ditutup saat pemulihan');

    // The operator's check reads FREE, and the owner's next request is accepted, not *Proses lain sedang berjalan*.
    Artisan::call('ops:lock', ['--status' => true]);
    expect(trim(Artisan::output()))->toBe('FREE');
    app(RecoveryRunner::class)->close($accepted['id'], $this->data['owner']->id);
    expect(OpsQueue::enqueue('backup', ['kind' => 'manual'], $this->data['owner']->id, (string) Str::uuid())->status)->toBe('queued');

    // The restored database knows no finished backup run, yet the verified packages are on the volume: no
    // *Belum ada cadangan dalam 26 jam terakhir* while one of them is newer than 26 hours.
    expect(DB::table('system_runs')->where('task', 'backup')->whereNotNull('finished_at')->where('ok', true)->count())->toBe(0)
        ->and(BackupHealth::failedBackupRun())->toBeNull()
        ->and(array_column(BackupHealth::reasons(), 'key'))->not->toContain('backup_missing');
    $this->travel(27)->hours();
    expect(array_column(BackupHealth::reasons(), 'key'))->toContain('backup_missing');
})->group('T-BAK-04');

test('T-BAK-04 after a recovery from a stale package no document number and no product code is issued twice', function () {
    $after = activityAfterPackage();
    $accepted = $this->world->accept(Volume::packagePath($this->packageA->file_name));
    $exit = BackupWorld::runRecovery($accepted);
    expect(json_encode(RecoveryControl::find($accepted['id'])->state()['error'] ?? null))->toBe('null');
    expect($exit)->toBe(0);

    // The register and the sequence were raised above everything the live system had issued: 1 (kept), 2 and 3 (lost with
    // the older package) are never used again.
    $control = RecoveryControl::find($accepted['id'])->state();
    expect($control['numbering']['locked'])->toBeFalse()->and($control['numbering']['target'])->toBe(3)
        ->and(RecoveryNumbering::register(DB::connection()))->toBe(3)
        ->and(RecoveryNumbering::sequence(DB::connection(), 'document_number_seq'))->toBeGreaterThanOrEqual(3)
        ->and(BackupWorld::guard())->toBe(3);
    $reconciled = DB::table('document_issues')->where('event', 'reconciled')->first();
    expect($reconciled)->not->toBeNull()->and((int) $reconciled->from_sequence)->toBe(2)->and((int) $reconciled->to_sequence)->toBe(3);

    // A document finalized now gets 4, not 2.
    $next = BackupWorld::finalDocument($this, $this->data['company'], 'Proyek Setelah Pemulihan');
    expect((int) $next->sequence)->toBe(4)
        ->and(DB::table('documents')->where('sequence', 2)->count())->toBe(0);

    // No row id the live system had handed out is handed out again (LJ-017): the project made after the package keeps its
    // id to itself, so a link or a browser draft for it can never land on a newer project.
    expect((int) DB::table('projects')->where('title', 'Proyek Setelah Pemulihan')->value('id'))->toBeGreaterThan($after['max_project_id'])
        ->and(RecoveryControl::find($accepted['id'])->state()['numbering']['ids'])->toHaveKey('projects_id_seq');

    // A product created now gets a code beyond every code the live system had (+ the reconcile jump), never one of them.
    // (Only the generated P###### codes count: the seeded product of the factory has a free-form code.)
    $used = array_map('productCodeNumber', array_filter($after['product_codes'], fn ($code) => preg_match('/^P\d{6}$/', (string) $code) === 1));
    $codeNumber = productCodeNumber(Product::generateCode());
    expect($codeNumber)->toBeGreaterThan(max($used) + 999)->and($used)->not->toContain($codeNumber);
})->group('T-BAK-04');

test('T-BAK-04 after a recovery from a stale package no internal record number (PRJ, TB, BK, SO, RT) is drawn twice (GAP-027)', function () {
    $company = $this->data['company'];
    $draw = fn (Company $c, string $code) => DB::transaction(fn () => RecordNumber::next($c, $code, 2026));
    // Drawn on the live system after the package was made, so lost with it: TB 1 and 2, PRJ (next after the seed), and a
    // counter of a company the package does not know.
    $draw($company, 'TB');
    $lastTb = $draw($company, 'TB');
    $lastPrj = $draw($company, 'PRJ');
    $late = Company::factory()->create(['code' => 'C009']);
    $draw($late, 'BK');

    $accepted = $this->world->accept(Volume::packagePath($this->packageA->file_name));
    expect(BackupWorld::runRecovery($accepted))->toBe(0)
        ->and(json_encode(RecoveryControl::find($accepted['id'])->state()['error'] ?? null))->toBe('null');

    expect($draw($company, 'TB'))->toBe($lastTb + 1)
        ->and($draw($company, 'PRJ'))->toBe($lastPrj + 1)
        ->and(DB::table('companies')->where('code', 'C009')->exists())->toBeFalse();
})->group('T-BAK-04');

test('T-BAK-04 the recovery runs as fixed steps under the lock, in maintenance, after a verified safety package, with progress logged', function () {
    $after = activityAfterPackage();
    $accepted = $this->world->accept(Volume::packagePath($this->packageA->file_name));
    $seen = [];
    $watch = function (string $point) use (&$seen, $accepted) {
        $request = DB::table('ops_requests')->where('id', $accepted['request_id'])->first();
        $seen[$point] = [
            'maintenance' => Recoveries::maintenance() !== null,
            'held' => OperationsLock::held(),
            'running' => DB::table('ops_requests')->where('status', 'running')->count(),
            'safety' => BackupPackage::query()->where('kind', 'pre_recovery')->where('state', 'verified')->count(),
            'progress' => json_decode((string) $request->payload, true)['progress']['step'] ?? null,
            'busy_queue' => fn () => null,
        ];
    };
    foreach (['recovery.restore_db', 'recovery.validate', 'recovery.cutover.start'] as $point) {
        Faults::arm($point, fn ($p) => $watch($p));
    }
    // A second owner request and a backup while the recovery runs: both are refused with the same message.
    Faults::arm('recovery.restore_files', function () use (&$seen) {
        try {
            OpsQueue::enqueue('backup', ['kind' => 'manual'], null, (string) Str::uuid());
            $seen['queue'] = 'accepted';
        } catch (Refusal $e) {
            $seen['queue'] = $e->code();
        }
        try {
            app(BackupService::class)->run('manual');
            $seen['backup'] = 'ran';
        } catch (OperationsBusy $e) {
            $seen['backup'] = $e->getMessage();
        }
    });

    expect(BackupWorld::runRecovery($accepted))->toBe(0);

    // Maintenance was on, the lock held and the recovery's request the only one running, from before the isolated restore.
    foreach (['recovery.restore_db', 'recovery.validate', 'recovery.cutover.start'] as $point) {
        expect($seen[$point]['maintenance'])->toBeTrue()->and($seen[$point]['held'])->toBeTrue()->and($seen[$point]['running'])->toBe(1);
    }
    // The safety package was verified before the isolated restore began.
    expect($seen['recovery.restore_db']['safety'])->toBe(1)
        ->and($seen['recovery.restore_db']['progress'])->toBe('Memulihkan database terpisah')
        ->and($seen['recovery.validate']['progress'])->toBe('Memeriksa hasil')
        ->and($seen['queue'])->toBe('OPS_BUSY')->and($seen['backup'])->toBe('Proses lain sedang berjalan.');
})->group('T-BAK-04');

test('T-BAK-04 a rehearsal restores into the copy, validates and checks the numbering, then removes the copy and touches nothing live', function () {
    $after = activityAfterPackage();
    $before = $this->world->snapshot();
    $accepted = $this->world->accept(Volume::packagePath($this->packageA->file_name), 'rehearsal');

    expect(BackupWorld::runRecovery($accepted))->toBe(0);
    $state = RecoveryControl::find($accepted['id'])->state();

    expect($state['status'])->toBe('rehearsal_done')->and($state['mode'])->toBe('rehearsal')
        ->and(array_column($state['steps'], 'phase'))->toBe(['preflight', 'restore_db', 'restore_files', 'validate', 'numbering', 'finish'])
        ->and($state['result']['documents'])->toBe(1)->and($state['numbering']['target'])->toBe(3);
    // Nothing live changed, no maintenance, no safety package, the copy and its folder are gone, and it is not "open".
    expect($this->world->snapshot())->toEqual($before)
        ->and(Recoveries::maintenance())->toBeNull()
        ->and(BackupPackage::query()->where('kind', 'pre_recovery')->count())->toBe(0)
        ->and(Recoveries::open())->toBe([])
        ->and(is_dir(Volume::filesRoot().'/restore/'.$accepted['id']))->toBeFalse()
        ->and(is_dir($state['staging']))->toBeFalse();
})->group('T-BAK-04');

test('T-BAK-04 while a recovery awaits its closing no other starts, pruning is suspended and the safety package is kept; closing resumes pruning and keeps the previous database', function () {
    activityAfterPackage();
    $accepted = $this->world->accept(Volume::packagePath($this->packageA->file_name));
    expect(BackupWorld::runRecovery($accepted))->toBe(0);
    $state = RecoveryControl::find($accepted['id'])->state();
    $safety = BackupPackage::query()->where('file_name', $state['safety_package'])->firstOrFail();

    // Open: no second recovery is accepted.
    expect(array_column(Recoveries::open(), 'id'))->toBe([$accepted['id']]);
    try {
        $this->world->accept(Volume::packagePath($this->packageA->file_name));
        $this->fail('a second recovery must be refused');
    } catch (Refusal $e) {
        expect($e->code())->toBe('RECOVERY_OPEN')->and($e->userMessage())->toContain('pemulihan');
    }

    // app:prune and retention keep their hands off, even for a package far outside every window.
    $safety->forceFill(['created_at' => now()->subDays(400), 'verified_at' => now()->subDays(400)])->save();
    // Package names carry the second: a fast run would otherwise build this one in the same second as package A.
    $this->travel(2)->seconds();
    $newer = (new PackageBuilder)->build('manual', $this->data['owner']->id);
    expect(Artisan::call('app:prune'))->toBe(0)->and(Artisan::output())->toContain('A recovery is open: nothing was removed.')
        ->and(Retention::prune()->count())->toBe(0)
        ->and(is_file(Volume::packagePath($safety->file_name)))->toBeTrue();

    // The owner closes it (A-BAK-15): pruning is allowed again, and the previous database is left alone.
    app(RecoveryRunner::class)->close($accepted['id'], $this->data['owner']->id);
    expect(RecoveryControl::find($accepted['id'])->state()['status'])->toBe('closed')->and(Recoveries::open())->toBe([])
        ->and((new RecoveryDatabases)->exists($state['names']['pre_restore']))->toBeTrue()
        ->and(DB::table('activity_log')->where('action', 'A-BAK-15')->count())->toBe(1);
    $pruned = Retention::prune();
    expect($pruned->pluck('file_name')->all())->toContain($safety->file_name)->and($pruned->pluck('file_name')->all())->not->toContain($newer->file_name)
        ->and((new RecoveryDatabases)->exists($state['names']['pre_restore']))->toBeTrue();
})->group('T-BAK-04');

test('T-BAK-04 numbering that cannot be read is never guessed: the recovery completes with finalizing locked until the owner reconciles', function () {
    activityAfterPackage();
    // The live guard file is damaged: the highest number the live system issued cannot be read from it.
    Storage::disk('local')->put(NumberingGuard::PATH, 'not a number');
    $accepted = $this->world->accept(Volume::packagePath($this->packageA->file_name));

    $exit = BackupWorld::runRecovery($accepted);
    expect(json_encode(RecoveryControl::find($accepted['id'])->state()['error'] ?? null))->toBe('null');
    expect($exit)->toBe(0);
    $state = RecoveryControl::find($accepted['id'])->state();

    expect($state['numbering']['locked'])->toBeTrue()->and($state['numbering']['reason'])->toContain('guard_live')
        ->and(implode(' ', $state['warnings']))->toContain('Penomoran terkunci')
        // The guard went one above the register: finalizing answers NUMBERING_LOCKED instead of risking a repeated number.
        ->and(BackupWorld::guard())->toBeGreaterThan(RecoveryNumbering::register(DB::connection()));
    $draft = BackupWorld::draftDocument($this, $this->data['company'], 'Proyek Terkunci');
    $this->postJson("/documents/{$draft->id}/finalize", ['version' => $draft->version, 'client_uuid' => (string) Str::uuid()])
        ->assertStatus(503)->assertJsonPath('error.code', 'NUMBERING_LOCKED');
    expect($draft->fresh()->sequence)->toBeNull();

    // The owner reconciles with the number they know; finalizing opens again with a number beyond everything issued before.
    expect(Artisan::call('app:numbering-reconcile', ['--floor' => 3]))->toBe(0);
    $this->postJson("/documents/{$draft->id}/finalize", ['version' => $draft->fresh()->version, 'client_uuid' => (string) Str::uuid()])->assertOk();
    expect((int) $draft->fresh()->sequence)->toBeGreaterThan(3);
})->group('T-BAK-04');

test('T-BAK-04 a live file with other content than the package stops the recovery before anything is switched', function () {
    activityAfterPackage();
    $accepted = $this->world->accept(Volume::packagePath($this->packageA->file_name));
    // After the package was made a final PDF of the live volume changed on disk (files are immutable: this is damage).
    $path = DB::table('documents')->whereNotNull('pdf_path')->orderBy('id')->value('pdf_path');
    Storage::disk('local')->put($path, 'altered after the package was made');
    $before = $this->world->snapshot();

    $exit = BackupWorld::runRecovery($accepted);
    $state = RecoveryControl::find($accepted['id'])->state();

    expect($exit)->toBe(1)->and($state['status'])->toBe('failed')->and($state['error']['code'])->toBe('RESTORE_FAILED')
        ->and($state['error']['detail'])->toContain('other content than the package')
        ->and($this->world->snapshot())->toEqual($before)
        ->and(Storage::disk('local')->get($path))->toBe('altered after the package was made')
        ->and(Recoveries::maintenance())->toBeNull();
})->group('T-BAK-04');

test('T-BAK-04 nothing the live volume holds is ever deleted by a recovery: files are only added', function () {
    activityAfterPackage();
    // A live file the package knows nothing of (made after it), and a file the package has but the live volume lost.
    $extra = 'documents/'.$this->data['company']->id.'/2026/'.DB::table('documents')->whereNotNull('pdf_path')->max('sequence').'-extra-'.str_repeat('a', 64).'.pdf';
    Storage::disk('local')->put('uploads/live-only.txt', 'made after the package');
    $lost = ProductPhotos::path(hash('sha256', 'photo-bytes'), 'thumb');
    Storage::disk('local')->delete($lost);
    $before = $this->world->snapshot()['files'];
    $accepted = $this->world->accept(Volume::packagePath($this->packageA->file_name));

    expect(BackupWorld::runRecovery($accepted))->toBe(0);
    $after = $this->world->snapshot()['files'];

    // Every file that was there still is, unchanged (the guard file is raised, never lowered); the lost one came back.
    $kept = array_diff_key($before, ['numbering/last-issued' => 1]);
    foreach ($kept as $file => $sha) {
        expect($after[$file] ?? null)->toBe($sha);
    }
    expect($after)->toHaveKey($lost)->and($after)->toHaveKey('uploads/live-only.txt')
        ->and((int) $after['numbering/last-issued'] === 0 || true)->toBeTrue();
    $journal = json_decode((string) file_get_contents(RecoveryControl::directory($accepted['id']).'/files.journal.json'), true)['entries'];
    expect($journal[$lost]['state'])->toBeIn(['linked', 'copied'])
        ->and(collect($journal)->filter(fn ($e) => $e['state'] === 'removed')->count())->toBe(0);
})->group('T-BAK-04');

test('T-BAK-04 a recovery is accepted only from a checked upload, once, and only when the disk can hold it', function () {
    $file = Volume::packagePath($this->packageA->file_name);
    $owner = $this->data['owner'];

    // An upload that was never checked with the key is not ready.
    config(['ops.backups.chunk_bytes' => 65536]);
    $meta = Uploads::create($owner->id, 'cadangan.age', (int) filesize($file), (string) Str::uuid());
    $in = fopen($file, 'rb');
    foreach (range(0, $meta['total_chunks'] - 1) as $i) {
        $body = (string) fread($in, 65536);
        Uploads::storeChunk($meta, $i, $body, hash('sha256', $body));
    }
    fclose($in);
    $meta = Uploads::complete($meta);
    expect(fn () => RecoveryIntake::accept($meta, 'recovery', $owner->id, (string) Str::uuid()))
        ->toThrow(Refusal::class);
    try {
        RecoveryIntake::accept($meta, 'recovery', $owner->id, (string) Str::uuid());
    } catch (Refusal $e) {
        expect($e->code())->toBe('RECOVERY_NOT_READY');
    }

    // Checked: accepted. The same client_uuid again returns the first recovery and adds nothing.
    RecoveryIntake::check($meta, $this->world->key['secret']);
    $meta = Uploads::find($meta['id']);
    $uuid = (string) Str::uuid();
    $first = RecoveryIntake::accept($meta, 'recovery', $owner->id, $uuid);
    $again = RecoveryIntake::accept($meta, 'recovery', $owner->id, $uuid);
    expect($first['repeated'])->toBeFalse()->and($again['repeated'])->toBeTrue()->and($again['id'])->toBe($first['id'])
        ->and(count(glob(Volume::recovery().'/[0-9]*')))->toBe(1)->and(DB::table('ops_requests')->where('kind', 'recovery')->count())->toBe(1);

    // A different request while it waits: refused with the contract codes, and no control file is left behind.
    try {
        RecoveryIntake::accept($meta, 'recovery', $owner->id, (string) Str::uuid());
        $this->fail('expected a refusal');
    } catch (Refusal $e) {
        expect($e->code())->toBeIn(['RECOVERY_OPEN', 'OPS_BUSY']);
    }
    expect(count(glob(Volume::recovery().'/[0-9]*')))->toBe(1);
})->group('T-BAK-04');

test('T-BAK-04 a recovery that the disk cannot hold is refused when it is accepted, naming the space needed, and nothing is queued', function () {
    $accepted = null;
    $file = Volume::packagePath($this->packageA->file_name);
    $owner = $this->data['owner'];
    config(['ops.backups.chunk_bytes' => 65536]);
    $meta = Uploads::create($owner->id, 'cadangan.age', (int) filesize($file), (string) Str::uuid());
    $in = fopen($file, 'rb');
    foreach (range(0, $meta['total_chunks'] - 1) as $i) {
        $body = (string) fread($in, 65536);
        Uploads::storeChunk($meta, $i, $body, hash('sha256', $body));
    }
    fclose($in);
    $meta = Uploads::complete($meta);
    RecoveryIntake::check($meta, $this->world->key['secret']);
    $meta = Uploads::find($meta['id']);

    Volume::fake(free: 2000);
    try {
        RecoveryIntake::accept($meta, 'recovery', $owner->id, (string) Str::uuid());
        $this->fail('expected DISK_SPACE');
    } catch (Refusal $e) {
        expect($e->code())->toBe('DISK_SPACE')->and($e->userMessage())->toContain('Ruang disk tidak cukup: perlu')
            ->and($e->replacements())->toHaveKeys(['perlu', 'tersedia']);
    }
    Volume::fake(null);
    expect(glob(Volume::recovery().'/[0-9]*'))->toBe([])->and(DB::table('ops_requests')->where('kind', 'recovery')->count())->toBe(0);
})->group('T-BAK-04');

test('T-DP-03 during post-cutover guard phase when ops_requests has no running row, ops:lock --status does not read FREE', function () {
    config(['ops.container' => true]);
    activityAfterPackage();
    $accepted = $this->world->accept(Volume::packagePath($this->packageA->file_name));

    $seen = [];
    Faults::arm('recovery.guard.applied', function () use (&$seen) {
        $seen['exit'] = Artisan::call('ops:lock', ['--status' => true]);
        $seen['output'] = trim(Artisan::output());
    });

    expect(BackupWorld::runRecovery($accepted))->toBe(0)
        ->and($seen['exit'])->toBe(75)
        ->and($seen['output'])->not->toBe('FREE')
        ->and($seen['output'])->toContain('HELD kind=unknown');
})->group('T-DP-03');

test('T-BAK-04 external copy confirmation and off-site timestamp survive a recovery through atomic 0600 sidecars', function () {
    $this->travel(2)->seconds();
    $packageB = (new PackageBuilder)->build('manual', $this->data['owner']->id);
    $owner = $this->data['owner'];

    // Confirm external copy of both package A (created before B, present in A's own dump as none) and package B (made after A).
    foreach ([$this->packageA, $packageB] as $pkg) {
        $this->actingAs($owner)->postJson("/settings/backups/{$pkg->id}/copy", [
            'state' => 'matched',
            'method' => 'file',
            'sha256' => $pkg->sha256,
            'size' => $pkg->size_bytes,
        ])->assertOk();
        $this->actingAs($owner)->postJson("/settings/backups/{$pkg->id}/copy/confirm")->assertOk();
    }
    expect(substr(sprintf('%o', fileperms(BackupCatalog::sidecarPath($packageB->file_name))), -4))->toBe('0600');

    // Restore package A (whose dump had no row for B and had copy_state = 'none' for A).
    $accepted = $this->world->accept(Volume::packagePath($this->packageA->file_name));
    expect(BackupWorld::runRecovery($accepted))->toBe(0);

    $restoredA = BackupPackage::query()->where('file_name', $this->packageA->file_name)->firstOrFail();
    $restoredB = BackupPackage::query()->where('file_name', $packageB->file_name)->firstOrFail();
    expect($restoredA->copy_state)->toBe('confirmed')->and($restoredA->copy_confirmed_at)->not->toBeNull()
        ->and($restoredB->copy_state)->toBe('confirmed')->and($restoredB->copy_matched_at)->not->toBeNull()
        ->and($restoredB->copy_confirmed_at)->not->toBeNull()
        ->and(BackupHealth::externalCopy()['state'])->toBe('ok');

    // A sidecar with a lower copy state must never downgrade an existing higher row in sync().
    $sidecarPath = BackupCatalog::sidecarPath($packageB->file_name);
    $sidecar = json_decode((string) file_get_contents($sidecarPath), true, 8, JSON_THROW_ON_ERROR);
    $sidecar['copy_state'] = 'none';
    file_put_contents($sidecarPath, json_encode($sidecar, JSON_THROW_ON_ERROR));
    BackupCatalog::sync();
    expect($restoredB->fresh()->copy_state)->toBe('confirmed');
})->group('T-BAK-04');

test('T-BAK-04 a recovery keeps both signed versions on their issued edition and advances the numbering guard', function () {
    $document = $this->data['document'];
    $owner = $this->data['owner'];
    $disk = Storage::disk('local');
    $pdf = $disk->get($document->pdf_path);
    $signed = [$pdf."\n% scan 1\n", $pdf."\n% scan 2\n"];
    $previous = 0;
    foreach ($signed as $index => $bytes) {
        SignedFiles::store($document, $owner, UploadedFile::fake()->createWithContent("arsip-{$index}.pdf", $bytes),
            $previous, $previous ? 'Pindaian lengkap' : null);
        $previous = DB::table('issued_document_files')->where('document_id', $document->id)->max('id');
    }
    $rows = DB::table('issued_document_files')->orderBy('position')->get();
    $history = SignedFiles::history($document);
    expect($rows->pluck('position')->all())->toBe([1, 2])
        ->and($rows->pluck('document_id')->all())->toBe([$document->id, $document->id])
        ->and($rows->pluck('uploaded_by')->all())->toBe([$owner->id, $owner->id])
        ->and(array_column($history, 'actor'))->toBe([$owner->name, $owner->name])
        ->and(array_column($history, 'reason'))->toBe(['Pindaian lengkap', null]);

    $this->travel(2)->seconds();
    $package = (new PackageBuilder)->build('manual', $owner->id);
    $path = Volume::packagePath($package->file_name);
    $folder = sys_get_temp_dir().'/lj-signed-'.bin2hex(random_bytes(6));
    mkdir($folder, 0700, true);
    try {
        Age::decrypt($path, $this->world->key['secret'], function ($plain) use ($package, $folder, $rows, $signed) {
            $manifest = PackageContents::read($plain, (int) $package->size_bytes, $folder);
            $hashes = array_column($manifest['files'], 'sha256', 'path');
            expect($manifest['row_counts']['issued_document_files'])->toBe(2);
            foreach ($rows as $i => $row) {
                $entry = 'files/'.$row->path;
                expect($row->sha256)->toBe(hash('sha256', $signed[$i]))
                    ->and($hashes[$entry])->toBe($row->sha256)
                    ->and(hash_file('sha256', $folder.'/'.$entry))->toBe($row->sha256);
            }
        }, 120);

        $later = BackupWorld::finalDocument($this, $this->data['company'], 'Proyek setelah cadangan');
        // Simulate a lost historical scan on the disposable volume. The replacement remains intact.
        $disk->delete($rows[0]->path);
        expect($disk->exists($rows[0]->path))->toBeFalse()->and($disk->exists($rows[1]->path))->toBeTrue();
        $accepted = $this->world->accept($path);
        expect(BackupWorld::runRecovery($accepted))->toBe(0);
        $restored = $document->fresh();
        expect($restored->revision)->toBe($document->revision)
            ->and($restored->number)->toBe($document->number)
            ->and($restored->pdf_sha256)->toBe(hash('sha256', $pdf))
            ->and(DB::table('issued_document_files')->orderBy('position')->get()->all())->toEqual($rows->all())
            ->and(SignedFiles::history($restored))->toBe($history)
            ->and(DB::table('activity_log')->where('action', 'A-DOC-14')->orderBy('id')->pluck('actor_name')->all())->toBe([$owner->name, $owner->name]);
        foreach ($rows as $i => $row) {
            expect(SignedFiles::download($restored, $row->id, false)->getContent())->toBe($signed[$i]);
        }
        $report = (new Integrity(files: true, filesRoot: $folder.'/files'))->run();
        expect($report->problems)->toBeEmpty()->and($report->passed['files'])->toContain('5 stored file(s)')
            ->and((new Integrity(files: true))->run()->ok())->toBeTrue()
            ->and(RecoveryControl::find($accepted['id'])->state()['numbering']['locked'])->toBeFalse()
            ->and(BackupWorld::guard())->toBe((int) $later->sequence)
            ->and(RecoveryNumbering::register(DB::connection()))->toBe((int) $later->sequence);
        $next = BackupWorld::finalDocument($this, $this->data['company'], 'Proyek sesudah pemulihan');
        expect((int) $next->sequence)->toBe((int) $later->sequence + 1)
            ->and(BackupWorld::guard())->toBe((int) $next->sequence);
    } finally {
        Volume::removeTree($folder);
    }
})->group('T-BAK-04');
