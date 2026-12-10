<?php

use App\Backup\BackupCatalog;
use App\Backup\PackageBuilder;
use App\Backup\Recoveries;
use App\Backup\Recovery\RecoveryControl;
use App\Backup\Recovery\RecoveryDatabases;
use App\Backup\Recovery\RecoveryNumbering;
use App\Backup\Volume;
use App\Models\BackupPackage;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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

    // A product created now gets a code beyond every code the live system had (+ the reconcile jump), never one of them.
    $used = array_map('productCodeNumber', $after['product_codes']);
    $codeNumber = productCodeNumber(Product::generateCode());
    expect($codeNumber)->toBeGreaterThan(max($used) + 999)->and($used)->not->toContain($codeNumber);
})->group('T-BAK-04');
