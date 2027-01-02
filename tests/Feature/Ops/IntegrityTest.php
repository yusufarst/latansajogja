<?php

use App\Backup\FileSet;
use App\Domain\Numbering\DocumentNumber;
use App\Domain\Numbering\NumberingGuard;
use App\Models\Client;
use App\Models\Company;
use App\Models\CompanySignatory;
use App\Models\Document;
use App\Models\Product;
use App\Models\Project;
use App\Models\Purchase;
use App\Models\PurchaseLine;
use App\Models\Supplier;
use App\Models\User;
use App\Ops\Integrity;
use App\Support\ProductPhotos;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\StockChecks;

/*
| T-OPS-02 `app:integrity` (docs/02 §6.6, BR-100, BR-42): recomputes every balance and purchase status, finds gaps and
| duplicates in TB/BK/SO numbers, duplicate document numbers and a document sequence below the register, reports a
| numbering guard above the register as a lock warning and, with --files, a photo without its thumbnail and a final PDF
| whose content no longer matches its SHA-256. It exits non-zero with a summary on a seeded inconsistency.
*/

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->company = Company::factory()->create(['code' => 'C001', 'legal_name' => 'CV Contoh C001', 'legal_form' => 'CV', 'address' => 'Jl. Contoh No. 1', 'city' => 'Yogyakarta', 'phone' => '0274 000000', 'email' => 'kantor@example.test']);
    $signatory = new CompanySignatory(['name' => 'Penanda Contoh', 'position' => 'Direktur', 'is_default' => true]);
    $signatory->company_id = $this->company->id;
    $signatory->save();
    $this->paper = Product::factory()->create(['name' => 'Kertas A4 80 g', 'unit' => 'rim', 'kind' => 'goods', 'track_stock' => true]);
    $this->owner = User::factory()->owner()->create();
    $this->actingAs($this->owner);
});

/** Two opening receipts: TB-C001-2026-0001 and -0002, two movements and the balance they explain. */
function opsIntStockedTwice(): void
{
    StockChecks::stock(test()->company, test()->paper, '10', 52_000);
    StockChecks::stock(test()->company, test()->paper, '5', 54_000);
}

/** A finalized quotation, through the same requests a user makes. */
function opsIntFinalDocument(string $title): Document
{
    $client = Client::factory()->create(['name' => 'Dinas Contoh Kota', 'address' => 'Jl. Klien Contoh No. 2', 'city' => 'Yogyakarta']);
    $project = Project::factory()->for(test()->company)->for($client)->withItems([['Kertas A4', '10', 58000]])->create(['title' => $title]);
    test()->post("/projects/{$project->id}/documents", ['type' => 'PNW', 'client_uuid' => (string) Str::uuid()])->assertSessionHasNoErrors();
    $document = Document::query()->where('project_id', $project->id)->latest('id')->firstOrFail();
    test()->postJson("/documents/{$document->id}/finalize", ['version' => $document->version, 'client_uuid' => (string) Str::uuid()])->assertOk();

    return $document->fresh();
}

/** Runs app:integrity and returns its exit code and output. */
function opsIntRun(array $options = []): array
{
    $code = Artisan::call('app:integrity', $options);

    return [$code, Artisan::output()];
}

test('T-OPS-02 a consistent database passes every check, exits 0 and records the run', function () {
    opsIntStockedTwice();
    opsIntFinalDocument('Pengadaan ATK Contoh');

    [$code, $output] = opsIntRun();

    expect($code)->toBe(0)
        ->and($output)->toContain('ok    balances: 1 balance(s) equal the sum of their movements')
        ->and($output)->toContain('ok    purchases')->toContain('ok    record-numbers')->toContain('ok    document-numbers')
        ->and($output)->toContain('ok    numbering-guard')->toContain('ok    schema')->toContain('ok    owner')
        ->and($output)->toContain('Integrity: 0 problem(s), 0 warning(s), 7 check(s) passed.')->not->toContain('FAIL');
    $run = DB::table('system_runs')->where('task', 'integrity')->sole();
    expect($run->ok)->toBeTrue()->and($run->finished_at)->not->toBeNull();
})->group('T-OPS-02');

test('T-OPS-02 a balance that its movements do not explain fails the run with a summary', function () {
    opsIntStockedTwice();
    DB::table('stock_balances')->where('product_id', $this->paper->id)->update(['quantity' => DB::raw('quantity + 1')]);

    [$code, $output] = opsIntRun();
    expect($code)->toBe(1)
        ->and($output)->toContain("FAIL  balances: company {$this->company->id} product {$this->paper->id}: balance 16.000")->toContain('but movements sum to 15.000')
        ->and($output)->toContain('Integrity: 1 problem(s)');
    expect(DB::table('system_runs')->where('task', 'integrity')->sole()->ok)->toBeFalse();

    // The value is checked as well, not only the quantity.
    DB::table('stock_balances')->where('product_id', $this->paper->id)->update(['quantity' => DB::raw('quantity - 1'), 'value' => DB::raw('value + 100')]);
    [$code, $output] = opsIntRun();
    expect($code)->toBe(1)->and($output)->toContain('FAIL  balances');
})->group('T-OPS-02');

test('T-OPS-02 a purchase whose status its receipts do not give fails the run', function () {
    $supplier = Supplier::factory()->create();
    $purchase = new Purchase(['company_id' => $this->company->id, 'supplier_id' => $supplier->id, 'status' => 'received', 'tax_mode' => 'none', 'order_date' => '2026-06-09', 'po_title' => 'Purchase Order']);
    $purchase->forceFill(['client_uuid' => (string) Str::uuid()])->save();
    $line = new PurchaseLine(['position' => 1, 'product_id' => $this->paper->id, 'name' => 'Kertas A4 80 g', 'quantity' => '10', 'unit' => 'rim', 'unit_price' => 52_000, 'into_stock' => true]);
    $line->purchase_id = $purchase->id;
    $line->save();

    [$code, $output] = opsIntRun();

    expect($code)->toBe(1)->and($output)->toContain("FAIL  purchases: purchase {$purchase->id} is received but its receipts give ordered");

    // A draft or cancelled purchase is not judged by its receipts.
    DB::table('purchases')->where('id', $purchase->id)->update(['status' => 'draft']);
    expect(opsIntRun()[0])->toBe(0);
})->group('T-OPS-02');

test('T-OPS-02 a gap or a repeat in the TB, BK or SO numbers fails the run', function () {
    opsIntStockedTwice();
    $second = DB::table('stock_records')->where('sequence', 2)->first();
    // Posted records are frozen by the database; the trigger is switched off inside the test's transaction only.
    DB::statement('alter table stock_records disable trigger stock_records_freeze');

    // A gap: 1 and 3.
    DB::table('stock_records')->where('id', $second->id)->update(['sequence' => 3, 'number' => 'TB-C001-2026-0003']);
    [$code, $output] = opsIntRun();
    expect($code)->toBe(1)->and($output)->toContain('FAIL  record-numbers: TB company '.$this->company->id.' year 2026: gap in the numbers (highest 3, 2 distinct)');

    // A repeat: the database forbids it, so the constraint is dropped inside the test's transaction.
    DB::statement('alter table stock_records drop constraint stock_records_sequence_unique');
    DB::table('stock_records')->where('id', $second->id)->update(['sequence' => 1, 'number' => 'TB-C001-2026-0001-bis']);
    [$code, $output] = opsIntRun();
    expect($code)->toBe(1)->and($output)->toContain('TB company '.$this->company->id.' year 2026: a number is used twice (2 records, 1 distinct numbers)');
})->group('T-OPS-02');

test('T-OPS-02 BK numbers are checked like TB numbers, per company and type', function () {
    StockChecks::stock($this->company, $this->paper, '10', 52_000);
    StockChecks::issue($this->company, [['product_id' => $this->paper->id, 'quantity' => '2']])->assertSessionHasNoErrors();
    $issue = DB::table('stock_records')->where('type', 'issue')->sole();
    expect($issue->number)->toBe('BK-C001-2026-0001')->and(opsIntRun()[0])->toBe(0);

    DB::statement('alter table stock_records disable trigger stock_records_freeze');
    DB::table('stock_records')->where('id', $issue->id)->update(['sequence' => 2, 'number' => 'BK-C001-2026-0002']);

    [$code, $output] = opsIntRun();
    expect($code)->toBe(1)->and($output)->toContain('FAIL  record-numbers: BK company '.$this->company->id.' year 2026: gap in the numbers (highest 2, 1 distinct)')
        ->and($output)->not->toContain('TB company');
})->group('T-OPS-02');

test('T-OPS-02 a document number used twice fails the run', function () {
    $first = opsIntFinalDocument('Proyek Satu');
    $second = opsIntFinalDocument('Proyek Dua');
    expect(opsIntRun()[0])->toBe(0);

    // The database forbids it (unique index, final rows frozen), so both are lifted inside the test's transaction.
    // Both independent uniqueness guards must exist before we simulate legacy corruption.
    expect(DB::scalar("select count(*) from pg_indexes where schemaname = current_schema() and tablename = 'documents' and indexname in ('documents_number_unique', 'documents_printed_root_number_unique')"))->toBe(2);
    DB::statement('drop index documents_printed_root_number_unique');
    DB::statement('drop index documents_number_unique');
    DB::statement('alter table documents disable trigger documents_freeze');
    DB::table('documents')->where('id', $second->id)->update(['sequence' => $first->sequence, 'number' => $first->number]);

    [$code, $output] = opsIntRun();

    expect($code)->toBe(1)
        ->and($output)->toContain("FAIL  document-numbers: document number with sequence {$first->sequence} revision 0 exists 2 times")
        ->and($output)->toContain("document number {$first->number} revision 0 exists 2 times");
})->group('T-OPS-02');

test('T-OPS-02 a document sequence below what the register already covers fails the run', function () {
    $current = (int) DB::selectOne('select last_value from document_number_seq')->last_value;
    // A number issued above the sequence (the register is raised instead of lowering the sequence, which a rollback cannot undo).
    $above = $current + 1_000;
    DocumentNumber::recordIssued(['company_id' => $this->company->id, 'number' => 'LJ/C001/INV/2026/'.$above, 'sequence' => $above, 'revision' => 0,
        'number_code' => 'INV', 'issue_year' => 2026, 'document_date' => '2026-06-10']);

    [$code, $output] = opsIntRun();

    expect($code)->toBe(1)->and($output)->toContain("FAIL  document-numbers: document_number_seq is at {$current}, below the highest issued or reserved sequence {$above}");
})->group('T-OPS-02');

test('T-OPS-02 a numbering guard above the register is a lock warning that does not fail the run', function () {
    NumberingGuard::raise(5);

    [$code, $output] = opsIntRun();

    expect($code)->toBe(0)
        ->and($output)->toContain('warn  numbering-guard: the guard (5) is above the register (0): finalizing stays locked until app:numbering-reconcile runs')
        ->and($output)->toContain('1 warning(s)');
    expect(DB::table('system_runs')->where('task', 'integrity')->sole()->ok)->toBeTrue();
})->group('T-OPS-02');

test('T-OPS-02 a database with users but no active owner fails the run', function () {
    $this->owner->forceFill(['is_active' => false])->save();

    [$code, $output] = opsIntRun();

    expect($code)->toBe(1)->and($output)->toContain('FAIL  owner: 1 user(s) but no active owner');
})->group('T-OPS-02');

/** A product with a stored photo of the given bytes: the file, and the thumbnail only when asked for. */
function opsIntPhoto(Product $product, string $bytes, bool $thumbnail): string
{
    $sha = hash('sha256', $bytes);
    Storage::disk('local')->put(ProductPhotos::path($sha, 'full'), $bytes);
    if ($thumbnail) {
        Storage::disk('local')->put(ProductPhotos::path($sha, 'thumb'), 'thumbnail');
    }
    DB::table('products')->where('id', $product->id)->update(['photo_sha256' => $sha]);

    return $sha;
}

test('T-OPS-02 --files reports a photo without its thumbnail and a final PDF whose content no longer matches its SHA-256', function () {
    $document = opsIntFinalDocument('Proyek Berkas');
    $sha = opsIntPhoto($this->paper, 'photo-bytes', thumbnail: true);

    [$code, $output] = opsIntRun(['--files' => '']);
    expect($code)->toBe(0)->and($output)->toContain('ok    files: 3 stored file(s) exist and match their hashes');

    // Without --files the stored files are not looked at at all.
    Storage::disk('local')->delete(ProductPhotos::path($sha, 'thumb'));
    Storage::disk('local')->put($document->pdf_path, 'not the PDF that was finalized');
    expect(opsIntRun()[0])->toBe(0);

    [$code, $output] = opsIntRun(['--files' => '']);
    expect($code)->toBe(1)
        ->and($output)->toContain("FAIL  files: product {$this->paper->id}: the thumbnail is missing")
        ->and($output)->toContain("document {$document->id} ({$document->number}): the final PDF does not match its SHA-256");

    // A missing original and a missing PDF are found too.
    Storage::disk('local')->delete([ProductPhotos::path($sha, 'full'), $document->pdf_path]);
    [$code, $output] = opsIntRun(['--files' => '']);
    expect($code)->toBe(1)->and($output)->toContain('the photo file is missing')->toContain('the final PDF is missing');
})->group('T-OPS-02');

test('T-OPS-02 --files=<folder> checks a restored copy of the files and refuses a folder that does not exist', function () {
    $document = opsIntFinalDocument('Proyek Salinan');
    $copy = sys_get_temp_dir().'/latansajogja-restored-'.getmypid().'-'.bin2hex(random_bytes(4));
    mkdir(dirname("{$copy}/{$document->pdf_path}"), 0775, true);

    try {
        [$code, $output] = opsIntRun(['--files' => $copy]);
        expect($code)->toBe(1)->and($output)->toContain('the final PDF is missing');

        copy(Storage::disk('local')->path($document->pdf_path), "{$copy}/{$document->pdf_path}");
        [$code, $output] = opsIntRun(['--files' => $copy]);
        expect($code)->toBe(0)->and($output)->toContain('1 stored file(s) exist and match');
    } finally {
        @unlink("{$copy}/{$document->pdf_path}");
        $dir = dirname("{$copy}/{$document->pdf_path}");
        while (str_starts_with($dir, $copy) && @rmdir($dir)) {
            $dir = dirname($dir);
        }
    }

    [$code, $output] = opsIntRun(['--files' => '/no/such/folder']);
    expect($code)->toBe(1)->and($output)->toContain('The files folder /no/such/folder does not exist.');
})->group('T-OPS-02');

test('T-OPS-02 --database checks another connection and writes no run to it', function () {
    config(['database.connections.ops_copy' => config('database.connections.pgsql')]);
    $before = DB::table('system_runs')->count();

    // The other connection is a separate session, so it sees the committed (empty) state: it passes and records nothing.
    expect(Artisan::call('app:integrity', ['--database' => 'ops_copy']))->toBe(0)
        ->and(Artisan::output())->toContain('Integrity: 0 problem(s)')
        ->and(DB::table('system_runs')->count())->toBe($before);
    DB::disconnect('ops_copy');

    // A copy that cannot be reached is a failed run, not a pass.
    config(['database.connections.ops_copy' => [...config('database.connections.pgsql'), 'port' => 1]]);
    expect(Artisan::call('app:integrity', ['--database' => 'ops_copy']))->toBe(1)
        ->and(Artisan::output())->toContain('The checks could not run');
})->group('T-OPS-02');

test('T-OPS-02 --files checks all signed versions for missing, truncated and altered files in the selected volume', function () {
    $document = opsIntFinalDocument('Penawaran bertanda tangan');
    $disk = Storage::disk('local');
    $pdf = $disk->get($document->pdf_path);
    $previous = 0;
    foreach (['arsip-awal.pdf', 'arsip-pengganti.pdf'] as $name) {
        $this->patch("/documents/{$document->id}", [
            'upload_signed' => true,
            'previous_file' => $previous,
            'replacement_reason' => $previous ? 'Pindaian lengkap' : null,
            'signed_file' => UploadedFile::fake()->createWithContent($name, $pdf),
        ])->assertSessionHasNoErrors();
        $previous = DB::table('issued_document_files')->where('document_id', $document->id)->max('id');
    }
    $versions = DB::table('issued_document_files')->where('document_id', $document->id)->orderBy('position')->get();
    expect($versions->pluck('position')->all())->toBe([1, 2]);
    [$first, $last] = $versions->all();
    $restored = Storage::fake('integrity-signed-restore');
    foreach ([$document->pdf_path, $first->path, $last->path] as $path) {
        $restored->put($path, $disk->get($path));
    }
    $local = ['--files' => ''];
    $copy = ['--files' => $restored->path('')];
    foreach ([$local, $copy] as $options) {
        [$code, $output] = opsIntRun($options);
        expect($code)->toBe(0)->and($output)->toContain('3 stored file(s) exist and match');
    }

    // The superseded upload must still be recoverable. A healthy replacement cannot hide its loss.
    $disk->delete($first->path);
    expect(opsIntRun()[0])->toBe(0)->and(opsIntRun($copy)[0])->toBe(0);
    [$code, $output] = opsIntRun($local);
    expect($code)->toBe(1)
        ->and($output)->toContain("FAIL  files: document {$document->id} signed version 1: the file is missing or unreadable")
        ->not->toContain($first->path)->not->toContain($first->original_name)->not->toContain($first->sha256);

    $disk->put($first->path, $pdf);
    $restored->put($first->path, '!'.substr($pdf, 1));
    $restored->put($last->path, substr($pdf, 1));
    [$code, $output] = opsIntRun($copy);
    expect($code)->toBe(1)
        ->and($output)->toContain("document {$document->id} signed version 1: the file does not match its SHA-256")
        ->toContain("document {$document->id} signed version 2: the file size does not match")
        ->not->toContain($first->path)->not->toContain($last->path)->not->toContain($restored->path(''))
        ->and(opsIntRun($local)[0])->toBe(0)
        ->and($restored->get($first->path))->toBe('!'.substr($pdf, 1))
        ->and(DB::table('issued_document_files')->orderBy('position')->get()->all())->toEqual($versions->all());
})->group('T-OPS-02');

test('T-OPS-02 signed versions can be absent only on a known older schema', function () {
    // Transaction-scoped schema fixtures. A missing table on a migrated database must fail closed.
    DB::statement('alter table issued_document_files rename to hidden_signed_versions');
    $failure = null;
    try {
        FileSet::referenced(DB::connection());
    } catch (RuntimeException $exception) {
        $failure = $exception->getMessage();
    }
    expect($failure)->toBe('The signed file register is missing.');
    $current = (new Integrity(files: true, olderSchemaAllowed: true))->run();
    expect($current->ok())->toBeFalse()
        ->and($current->problems)->toContain('files: the signed file register is missing');

    $migration = '2027_01_02_000001_add_company_document_profiles_and_version_files';
    expect(DB::table('migrations')->where('migration', $migration)->delete())->toBe(1);
    expect(FileSet::referenced(DB::connection()))->toBe([]);
    $older = (new Integrity(files: true, olderSchemaAllowed: true))->run();
    expect($older->ok())->toBeTrue()
        ->and($older->warnings[0])->toContain('migration(s) of this release have not run')
        ->and($older->passed['files'])->toContain('0 stored file(s)')
        ->and((new Integrity(files: true))->run()->ok())->toBeFalse();
})->group('T-OPS-02');
