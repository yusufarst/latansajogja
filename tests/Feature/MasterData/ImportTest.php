<?php

use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\Support\Xlsx;

/*
| T-IMP-01 Master-data import (S-54, A-IMP-01…A-IMP-03; docs/05-FLOWS.md §5.6, docs/03 §3.10 `import_previews`).
|
| The fixed contract these tests describe (the shape the implementation follows):
|
| - Routes: GET /imports (S-54, Inertia `imports/index`), GET /imports/templates/{kind}, POST /imports/preview (`kind`, `file`),
|   POST /imports/{token}/apply. Kinds: clients, suppliers, products. The preview redirects to GET /imports?token={uuid}.
| - Templates: sheet `Data` (header row, one synthetic example row) and sheet `Petunjuk` (the instructions); headers below.
| - Matching: clients and suppliers by name; products by `Kode barang` when filled, else by name. A name matches after trimming,
|   collapsing spaces and ignoring case. An empty cell on a matched record keeps the stored value; an import never erases
|   data, never removes a barcode and never changes a record's active state. A matched row counts as `diperbarui`, and nothing is
|   written for it when no value differs (no version bump).
| - Files are xlsx by content (zip with a workbook part, no macros), at most 5 MB and 5,000 non-empty data rows; the first sheet
|   is read; columns match by name (trimmed, any case, any order, extra columns ignored); text is kept as text, never a formula.
| - Preview page props: `kinds`, `preview` (null, or token, kind, kind_label, counts {created, updated, errors},
|   rows [{row, status new|updated|error, name, code, reasons}], expires_at, applied, result {created, updated, skipped}|null)
|   and `availability['A-IMP-03']`. Row numbers are the Excel row numbers (header = 1; empty rows are skipped silently).
| - Apply: one transaction; one `A-IMP-03` activity entry with changes {kind, created, updated, skipped} as [null, value] pairs
|   and no per-record entries; rows are validated again; the token is claimed once (`applied_at`), a repeat returns the first result.
| - Errors travel in the session error bag: `file` (preview) and `token` (apply, and the preview redirect target is S-54).
*/

/** The headers of each template, in template order (the labels of the forms of S-50, S-52 and S-53). */
function importHeaders(string $kind): array
{
    return [
        'clients' => ['Nama', 'Jenis', 'Alamat', 'Kota', 'NPWP', 'Telepon', 'Email', 'Catatan'],
        'suppliers' => ['Nama', 'Nama kontak', 'Alamat', 'Kota', 'NPWP', 'Telepon', 'Email', 'Catatan'],
        'products' => ['Kode barang', 'Nama', 'Jenis', 'Satuan', 'Harga jual', 'Barcode', 'Spesifikasi', 'Lacak stok'],
    ][$kind];
}

/** An admin with the import toggle, signed in. */
function importActor(): User
{
    $admin = User::factory()->admin()->create(['can_import' => true]);
    test()->actingAs($admin);

    return $admin;
}

/** One sheet row from a header => value map; a header that is not given is an empty cell, `[]` is an empty row. */
function importRow(string $kind, array $values): array
{
    return array_map(fn (string $header) => $values[$header] ?? null, importHeaders($kind));
}

/** The header row and the data rows of a file. @param  list<array<string, mixed>>  $rows */
function importFile(string $kind, array $rows): array
{
    return [importHeaders($kind), ...array_map(fn (array $row) => importRow($kind, $row), $rows)];
}

/** @param  list<array<string, mixed>>  $rows */
function importPreview(string $kind, array $rows, string $name = 'impor.xlsx'): TestResponse
{
    return test()->post('/imports/preview', ['kind' => $kind, 'file' => Xlsx::upload(importFile($kind, $rows), $name)]);
}

/** A preview that is accepted: the redirect to S-54 with the token. */
function importAccepted(TestResponse $response): TestResponse
{
    return $response->assertSessionHasNoErrors()->assertRedirectContains('/imports?token=');
}

/** The token of an accepted preview. */
function importTokenOf(TestResponse $response): string
{
    parse_str((string) parse_url((string) importAccepted($response)->headers->get('Location'), PHP_URL_QUERY), $query);

    return (string) $query['token'];
}

/** Uploads rows and opens S-54 with their preview. @param  list<array<string, mixed>>  $rows */
function importShow(string $kind, array $rows): TestResponse
{
    return test()->get((string) importAccepted(importPreview($kind, $rows))->headers->get('Location'));
}

/** The bytes of a download, whether the response streams, sends a file or holds the content. */
function importBytes(TestResponse $response): string
{
    $base = $response->baseResponse;

    return match (true) {
        $base instanceof BinaryFileResponse => (string) file_get_contents($base->getFile()->getPathname()),
        $base instanceof StreamedResponse => $response->streamedContent(),
        default => (string) $response->getContent(),
    };
}

/** Everything an import must not touch before the apply, with the code sequence (`nextval` never rolls back). */
function importBusinessCounts(): array
{
    $counts = [];
    foreach (['clients', 'client_units', 'client_contacts', 'suppliers', 'products', 'product_barcodes', 'activity_log'] as $table) {
        $counts[$table] = DB::table($table)->count();
    }

    return [...$counts, 'code_seq' => (array) DB::selectOne('select last_value, is_called from product_code_seq')];
}

// ---------- A-IMP-01 templates ----------

test('A-IMP-01 each template downloads as an xlsx with its headers, one synthetic example row and an instructions sheet', function () {
    importActor();
    $required = ['clients' => ['Nama'], 'suppliers' => ['Nama'], 'products' => ['Nama', 'Satuan', 'Harga jual']];

    foreach (['clients' => 'template-klien.xlsx', 'suppliers' => 'template-supplier.xlsx', 'products' => 'template-barang.xlsx'] as $kind => $file) {
        $response = $this->get("/imports/templates/{$kind}")->assertOk();
        expect($response->headers->get('Content-Type'))->toStartWith('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->and($response->headers->get('Content-Disposition'))->toContain('attachment')->toContain($file);

        $bytes = importBytes($response);
        $sheets = Xlsx::read($bytes);
        expect(array_keys($sheets))->toBe(['Data', 'Petunjuk'])
            ->and($sheets['Data'][0])->toBe(importHeaders($kind))
            ->and($sheets['Data'])->toHaveCount(2)
            ->and(Xlsx::hasFormulas($bytes))->toBeFalse();

        // The example row fills every required column, and no cell starts with = + - @ (so none needs the formula guard).
        $example = array_combine(importHeaders($kind), $sheets['Data'][1]);
        foreach ($required[$kind] as $header) {
            expect($example[$header])->not->toBeNull("{$kind}: {$header} of the example row");
        }
        foreach (array_filter($example, 'is_string') as $header => $text) {
            expect($text)->not->toMatch('/^[=+\-@]/', "{$kind}: {$header} starts with a formula character");
        }
        if ($kind === 'products') {
            expect($example['Harga jual'])->toBeInt();
        }

        // The instructions name every column.
        $instructions = array_merge(...$sheets['Petunjuk']);
        foreach (importHeaders($kind) as $header) {
            expect($instructions)->toContain($header);
        }
    }
})->group('T-IMP-01');

test('A-IMP-01 a downloaded template is itself a valid import file and writes nothing', function () {
    importActor();

    foreach (['clients', 'suppliers', 'products'] as $kind) {
        $bytes = importBytes($this->get("/imports/templates/{$kind}")->assertOk());
        $before = importBusinessCounts();

        $response = $this->post('/imports/preview', ['kind' => $kind, 'file' => Xlsx::uploadBytes($bytes, 'template.xlsx')]);

        $this->get((string) importAccepted($response)->headers->get('Location'))->assertInertia(fn ($page) => $page
            ->component('imports/index')->where('preview.kind', $kind)
            ->where('preview.counts', ['created' => 1, 'updated' => 0, 'errors' => 0]));
        expect(importBusinessCounts())->toBe($before);
    }
})->group('T-IMP-01');

test('A-IMP-01 an unknown template kind is 404', function () {
    importActor();

    foreach (['orders', 'client', 'CLIENTS', 'products.xlsx'] as $kind) {
        $this->get("/imports/templates/{$kind}")->assertNotFound();
    }
})->group('T-IMP-01');

// ---------- A-IMP-02 refusals ----------

/** @return array{0: UploadedFile, 1: string} the upload and the message the preview answers with */
function importRefusal(string $case): array
{
    $format = 'Format file harus .xlsx (Buku Kerja Excel). Simpan ulang dari Excel, lalu unggah lagi.';
    $macro = 'File makro (.xlsm) ditolak. Simpan sebagai Buku Kerja Excel (.xlsx) tanpa makro.';
    $workbook = importFile('clients', [['Nama' => 'Klien Uji']]);

    return match ($case) {
        'a legacy .xls' => [Xlsx::uploadBytes(Xlsx::legacyXls(), 'lama.xls'), $format],
        'a legacy .xls renamed .xlsx' => [Xlsx::uploadBytes(Xlsx::legacyXls(), 'lama.xlsx'), $format],
        'a macro workbook .xlsm' => [Xlsx::uploadBytes(Xlsx::bytes(['Data' => $workbook], macro: true), 'makro.xlsm'), $macro],
        'a macro workbook renamed .xlsx' => [Xlsx::uploadBytes(Xlsx::bytes(['Data' => $workbook], macro: true), 'makro.xlsx'), $macro],
        'a csv' => [Xlsx::uploadBytes("Nama\nKlien Uji\n", 'data.csv'), $format],
        'a csv renamed .xlsx' => [Xlsx::uploadBytes("Nama\nKlien Uji\n", 'data.xlsx'), $format],
        'a zip that is no workbook' => [Xlsx::uploadBytes(Xlsx::zip(['[Content_Types].xml' => '<Types/>', 'word/document.xml' => '<document/>']), 'bukan.xlsx'), $format],
    };
}

test('A-IMP-02 the preview refuses .xls, .xlsm and other formats by content with a clear message', function (string $case) {
    importActor();
    [$file, $message] = importRefusal($case);
    $before = importBusinessCounts();

    $this->post('/imports/preview', ['kind' => 'clients', 'file' => $file])->assertSessionHasErrors(['file' => $message]);

    expect(DB::table('import_previews')->count())->toBe(0)->and(importBusinessCounts())->toBe($before);
})->with([
    'a legacy .xls', 'a legacy .xls renamed .xlsx', 'a macro workbook .xlsm', 'a macro workbook renamed .xlsx',
    'a csv', 'a csv renamed .xlsx', 'a zip that is no workbook',
])->group('T-IMP-01');

test('A-IMP-02 the preview refuses a file above 5 MB before reading it', function () {
    importActor();

    $this->post('/imports/preview', ['kind' => 'clients', 'file' => UploadedFile::fake()->create('besar.xlsx', 5 * 1024 + 1)])
        ->assertSessionHasErrors(['file' => 'Ukuran file maksimal 5 MB. Pecah menjadi beberapa file.']);

    expect(DB::table('import_previews')->count())->toBe(0);
})->group('T-IMP-01');

test('A-IMP-02 a zip bomb is refused by the declared unpacked size, before any part of it is read', function () {
    importActor();
    $rows = importFile('clients', [['Nama' => 'Klien Uji']]);

    // A few dozen KB on the wire, 51 MB once unpacked: far under the 5 MB upload limit, over the 50 MB unpacked limit.
    $bomb = Xlsx::inflated(51, $rows);
    expect(strlen($bomb))->toBeLessThan(5 * 1024 * 1024);
    $this->post('/imports/preview', ['kind' => 'clients', 'file' => Xlsx::uploadBytes($bomb, 'bom.xlsx')])
        ->assertSessionHasErrors(['file' => 'Isi file terlalu besar setelah dibuka (di atas 50 MB). Pecah menjadi beberapa file.']);
    expect(DB::table('import_previews')->count())->toBe(0)->and(Client::query()->count())->toBe(0);

    // The limit is on the total, not on the compression: the same workbook at 40 MB unpacked is read as any other.
    $fine = Xlsx::inflated(40, $rows);
    $this->get((string) importAccepted($this->post('/imports/preview', ['kind' => 'clients', 'file' => Xlsx::uploadBytes($fine, 'padat.xlsx')]))->headers->get('Location'))
        ->assertInertia(fn ($page) => $page->where('preview.counts', ['created' => 1, 'updated' => 0, 'errors' => 0]));
})->group('T-IMP-01');

test('A-IMP-02 the preview refuses 5,001 rows and accepts 5,000, empty rows not counted', function () {
    importActor();
    $make = fn (int $n) => array_map(fn (int $i) => ['Nama' => "Klien Massal {$i}"], range(1, $n));

    importPreview('clients', $make(5001))
        ->assertSessionHasErrors(['file' => 'File berisi lebih dari 5.000 baris. Pecah menjadi beberapa file.']);
    expect(DB::table('import_previews')->count())->toBe(0);

    $response = importPreview('clients', [...$make(5000), ...array_fill(0, 10, [])]);
    $this->get((string) importAccepted($response)->headers->get('Location'))->assertInertia(fn ($page) => $page
        ->where('preview.counts', ['created' => 5000, 'updated' => 0, 'errors' => 0]));
    expect(Client::query()->count())->toBe(0);
})->group('T-IMP-01');

test('A-IMP-02 the preview refuses wrong headers and names the columns that are missing', function () {
    importActor();
    $send = fn (string $kind, string $bytes) => $this->post('/imports/preview', ['kind' => $kind, 'file' => Xlsx::uploadBytes($bytes, 'impor.xlsx')]);
    $without = fn (array $drop) => array_values(array_diff(importHeaders('clients'), $drop));

    $send('clients', Xlsx::rows([$without(['Kota']), ['Klien Uji']]))
        ->assertSessionHasErrors(['file' => 'File tidak sesuai template: kolom Kota tidak ditemukan.']);
    $send('clients', Xlsx::rows([$without(['Kota', 'Email']), ['Klien Uji']]))
        ->assertSessionHasErrors(['file' => 'File tidak sesuai template: kolom Kota, Email tidak ditemukan.']);
    // A column with another name is a missing column; the products file is no clients file.
    $send('clients', Xlsx::rows([['Nama klien', ...array_slice(importHeaders('clients'), 1)], ['Klien Uji']]))
        ->assertSessionHasErrors(['file' => 'File tidak sesuai template: kolom Nama tidak ditemukan.']);
    $send('clients', Xlsx::rows(importFile('products', [['Nama' => 'Barang Uji', 'Satuan' => 'pcs', 'Harga jual' => 1000]])))
        ->assertSessionHasErrors(['file' => 'File tidak sesuai template: kolom Alamat, Kota, NPWP, Telepon, Email, Catatan tidak ditemukan.']);
    // An empty sheet has no header at all; only the first sheet is read, whatever the later ones hold.
    $all = 'File tidak sesuai template: kolom '.implode(', ', importHeaders('clients')).' tidak ditemukan.';
    $send('clients', Xlsx::rows([]))->assertSessionHasErrors(['file' => $all]);
    $send('clients', Xlsx::bytes(['Lembar1' => [['x']], 'Data' => importFile('clients', [['Nama' => 'Klien Uji']])]))->assertSessionHasErrors(['file' => $all]);

    expect(DB::table('import_previews')->count())->toBe(0);
})->group('T-IMP-01');

test('A-IMP-02 headers match by name: any order, any case, spaces around, and extra columns are ignored', function () {
    importActor();
    $headers = ['  EMAIL ', 'nama', 'Kota', 'Jenis', 'Alamat', 'npwp', 'Telepon', 'Catatan', 'Kolom Tambahan'];

    $response = $this->post('/imports/preview', ['kind' => 'clients', 'file' => Xlsx::upload([
        $headers, ['a@contoh.test', 'Klien Urutan', 'Sleman', 'Sekolah', 'Jl. A', null, null, null, 'diabaikan'],
    ])]);
    $this->post('/imports/'.importTokenOf($response).'/apply')->assertSessionHasNoErrors();

    expect(Client::query()->sole()->only(['name', 'email', 'city', 'kind', 'address']))
        ->toBe(['name' => 'Klien Urutan', 'email' => 'a@contoh.test', 'city' => 'Sleman', 'kind' => 'sekolah', 'address' => 'Jl. A']);
})->group('T-IMP-01');

test('A-IMP-02 a missing file and an unknown kind are refused', function () {
    importActor();

    $this->post('/imports/preview', ['kind' => 'clients'])->assertSessionHasErrors(['file' => 'Pilih file .xlsx terlebih dahulu.']);
    $this->post('/imports/preview', ['kind' => 'orders', 'file' => Xlsx::upload(importFile('clients', []))])->assertSessionHasErrors('kind');
    $this->post('/imports/preview', ['file' => Xlsx::upload(importFile('clients', []))])->assertSessionHasErrors('kind');
})->group('T-IMP-01');

// ---------- A-IMP-02 preview ----------

test('A-IMP-02 the preview shows new, updated and error rows with their reasons and writes nothing to business tables', function () {
    $admin = importActor();
    $this->freezeSecond();
    Client::factory()->create(['name' => 'Dinas Pendidikan Contoh', 'city' => 'Yogyakarta', 'phone' => '0274-111']);
    $bytes = Xlsx::rows(importFile('clients', [
        ['Nama' => 'SMA Negeri 2 Contoh', 'Jenis' => 'Sekolah', 'Alamat' => 'Jl. Contoh No. 2', 'Kota' => 'Sleman', 'NPWP' => '01.234.567.8-901.000',
            'Telepon' => '+62 812-0000-0001', 'Email' => 'info@contoh.test', 'Catatan' => '=Bukan rumus'],
        ['Nama' => '  dinas   pendidikan contoh ', 'Kota' => 'Bantul'],
        ['Nama' => 'Klien NPWP Salah', 'NPWP' => '123'],
        [],
        ['Nama' => 'Klien Jenis Salah', 'Jenis' => 'Toko'],
        ['Nama' => 'sma negeri 2 contoh'],
        ['Kota' => 'Tanpa Nama'],
        ['Nama' => str_repeat('A', 256)],
        ['Nama' => 'Klien Email Salah', 'Email' => 'bukan-email'],
    ]));
    $before = importBusinessCounts();

    $response = $this->post('/imports/preview', ['kind' => 'clients', 'file' => Xlsx::uploadBytes($bytes, 'klien.xlsx')]);

    $this->get((string) importAccepted($response)->headers->get('Location'))->assertInertia(fn ($page) => $page
        ->component('imports/index')
        ->where('preview.kind', 'clients')->where('preview.kind_label', 'Klien')->where('preview.applied', false)->where('preview.result', null)
        ->where('preview.counts', ['created' => 1, 'updated' => 1, 'errors' => 6])
        ->has('preview.rows', 8)
        ->where('preview.rows.0.row', 2)->where('preview.rows.0.status', 'new')->where('preview.rows.0.name', 'SMA Negeri 2 Contoh')->where('preview.rows.0.reasons', [])
        ->where('preview.rows.1.row', 3)->where('preview.rows.1.status', 'updated')->where('preview.rows.1.name', 'Dinas Pendidikan Contoh')
        ->where('preview.rows.2.row', 4)->where('preview.rows.2.status', 'error')->where('preview.rows.2.reasons', ['NPWP harus 15 atau 16 angka.'])
        // Row 5 is empty and skipped silently; the numbers stay the Excel row numbers.
        ->where('preview.rows.3.row', 6)->where('preview.rows.3.status', 'error')
        ->where('preview.rows.3.reasons', ['Jenis tidak dikenal. Pilih salah satu: Instansi, Sekolah, Universitas, Perusahaan, Perorangan, Lainnya.'])
        ->where('preview.rows.4.row', 7)->where('preview.rows.4.reasons', ['Baris ini sama dengan baris 2 di file.'])
        ->where('preview.rows.5.row', 8)->where('preview.rows.5.reasons', ['Nama wajib diisi.'])
        ->where('preview.rows.6.row', 9)->where('preview.rows.6.reasons', ['Nama maksimal 255 karakter.'])
        ->where('preview.rows.7.row', 10)->where('preview.rows.7.reasons', ['Email tidak valid.'])
        ->where('availability.A-IMP-03', ['visible' => true, 'enabled' => true, 'reason' => null]));

    // Only the preview row was written: no client, no activity entry, no product code drawn.
    expect(importBusinessCounts())->toBe($before);
    $stored = DB::table('import_previews')->sole();
    expect($stored->kind)->toBe('clients')->and($stored->user_id)->toBe($admin->id)
        ->and($stored->file_sha256)->toBe(hash('sha256', $bytes))->and($stored->applied_at)->toBeNull()
        ->and(json_decode($stored->summary, true))->toMatchArray(['created' => 1, 'updated' => 1, 'errors' => 6])
        ->and(Carbon::parse($stored->expires_at)->isBetween(now()->addMinutes(30)->subSeconds(5), now()->addMinutes(30)->addSeconds(5)))->toBeTrue()
        ->and(Str::isUuid($stored->token))->toBeTrue();
})->group('T-IMP-01');

test('A-IMP-02 clients match by name after trimming, spaces and case; two clients of one name are not guessed; inactive ones stay inactive', function () {
    importActor();
    Client::factory()->count(2)->create(['name' => 'Dinas Kembar']);
    $inactive = Client::factory()->create(['name' => 'Klien Nonaktif', 'city' => 'Lama', 'is_active' => false]);

    $this->get((string) importAccepted(importPreview('clients', [
        ['Nama' => 'dinas  KEMBAR'],
        ['Nama' => ' klien nonaktif ', 'Kota' => 'Baru'],
    ]))->headers->get('Location'))->assertInertia(fn ($page) => $page
        ->where('preview.counts', ['created' => 0, 'updated' => 1, 'errors' => 1])
        ->where('preview.rows.0.status', 'error')
        ->where('preview.rows.0.reasons', ['Nama cocok dengan lebih dari satu klien. Perbaiki di halaman Klien.'])
        ->where('preview.rows.1.status', 'updated'));

    $token = DB::table('import_previews')->value('token');
    $this->post("/imports/{$token}/apply")->assertSessionHasNoErrors();
    expect($inactive->fresh()->only(['city', 'is_active']))->toBe(['city' => 'Baru', 'is_active' => false])
        ->and(Client::query()->count())->toBe(3);
})->group('T-IMP-01');

test('A-IMP-02 suppliers are created and updated by name with the fields of the supplier form', function () {
    importActor();
    $existing = Supplier::factory()->create(['name' => 'UD Grosir Contoh', 'city' => 'Bantul']);

    $token = importTokenOf(importPreview('suppliers', [
        ['Nama' => 'CV Pemasok Baru', 'Nama kontak' => 'Ibu Contoh', 'Alamat' => 'Jl. Pemasok No. 5', 'Kota' => 'Sleman', 'NPWP' => '012345678901000',
            'Telepon' => '0274-222', 'Email' => 'cv@contoh.test', 'Catatan' => 'Pemasok kertas'],
        ['Nama' => 'ud grosir contoh', 'Nama kontak' => 'Pak Contoh'],
        ['Kota' => 'Tanpa Nama'],
    ]));
    $this->get("/imports?token={$token}")->assertInertia(fn ($page) => $page
        ->where('preview.counts', ['created' => 1, 'updated' => 1, 'errors' => 1])->where('preview.rows.2.reasons', ['Nama wajib diisi.']));

    $this->post("/imports/{$token}/apply")->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.toast.message', 'Impor selesai: 1 baru, 1 diperbarui.');

    expect(Supplier::query()->count())->toBe(2)
        ->and(Supplier::query()->where('name', 'CV Pemasok Baru')->first()->only(['contact_name', 'address', 'city', 'npwp', 'phone', 'email', 'notes', 'is_active']))
        ->toBe(['contact_name' => 'Ibu Contoh', 'address' => 'Jl. Pemasok No. 5', 'city' => 'Sleman', 'npwp' => '012345678901000',
            'phone' => '0274-222', 'email' => 'cv@contoh.test', 'notes' => 'Pemasok kertas', 'is_active' => true])
        ->and($existing->fresh()->only(['contact_name', 'city', 'version']))->toBe(['contact_name' => 'Pak Contoh', 'city' => 'Bantul', 'version' => 2]);
})->group('T-IMP-01');

test('A-IMP-02 products match by code, else by name, and carry the reasons of the product form', function () {
    importActor();
    Product::factory()->create(['code' => 'KRT-01', 'name' => 'Kertas A4 80 g', 'unit' => 'rim', 'default_price' => 50000]);
    $pulpen = Product::factory()->create(['code' => 'ATK-02', 'name' => 'Pulpen Hitam']);
    $pulpen->barcodes()->create(['barcode' => '0099887766']);
    $row = ['Satuan' => 'pcs', 'Harga jual' => 1000];

    $this->get((string) importAccepted(importPreview('products', [
        ['Nama' => 'Spidol Permanen', 'Jenis' => 'Barang', 'Satuan' => 'pcs', 'Harga jual' => 8500, 'Barcode' => '8991234500011; 8991234500028'],
        ['Kode barang' => 'krt-01', 'Harga jual' => 52500, 'Barcode' => '222'],
        ['Nama' => ' pulpen  hitam ', 'Harga jual' => 3000],
        ['Kode barang' => 'JASA-01', 'Nama' => 'Jasa Pasang', 'Jenis' => 'Jasa', 'Satuan' => 'paket', 'Harga jual' => 250000, 'Lacak stok' => 'Ya'],
        ['Nama' => 'Barcode Bentrok', ...$row, 'Barcode' => '0099887766'],
        ['Nama' => 'Harga Pecahan', 'Satuan' => 'pcs', 'Harga jual' => '12.5'],
        ['Nama' => 'Tanpa Satuan Harga'],
        ['Kode barang' => '0099887766', 'Nama' => 'Kode Bentrok', ...$row],
        ['Nama' => 'Harga Negatif', 'Satuan' => 'pcs', 'Harga jual' => -1],
        ['Nama' => 'Jenis Salah', 'Jenis' => 'Paket', ...$row],
        ['Nama' => 'Lacak Salah', ...$row, 'Lacak stok' => 'mungkin'],
        ['Nama' => 'Barcode Ganda A', ...$row, 'Barcode' => 'DUP-1'],
        ['Nama' => 'Barcode Ganda B', ...$row, 'Barcode' => 'DUP-1'],
        ['Kode barang' => str_repeat('K', 65), 'Nama' => 'Kode Panjang', ...$row],
    ]))->headers->get('Location'))->assertInertia(fn ($page) => $page
        ->where('preview.counts', ['created' => 2, 'updated' => 2, 'errors' => 10])
        ->where('preview.rows.0', ['row' => 2, 'status' => 'new', 'name' => 'Spidol Permanen', 'code' => null, 'reasons' => []])
        // By code (any case): the stored name and code show for a row that leaves the name empty.
        ->where('preview.rows.1', ['row' => 3, 'status' => 'updated', 'name' => 'Kertas A4 80 g', 'code' => 'KRT-01', 'reasons' => []])
        ->where('preview.rows.2', ['row' => 4, 'status' => 'updated', 'name' => 'Pulpen Hitam', 'code' => 'ATK-02', 'reasons' => []])
        ->where('preview.rows.3.reasons', ['Jasa tidak bisa dilacak stoknya.'])
        ->where('preview.rows.4.reasons', ['Kode sudah dipakai Pulpen Hitam.'])
        ->where('preview.rows.5.reasons', ['Harga jual harus bilangan bulat rupiah, 0 atau lebih.'])
        ->where('preview.rows.6.reasons', ['Satuan wajib diisi.', 'Harga jual wajib diisi.'])
        ->where('preview.rows.7.reasons', ['Kode atau barcode sudah dipakai Pulpen Hitam.'])
        ->where('preview.rows.8.reasons', ['Harga jual harus bilangan bulat rupiah, 0 atau lebih.'])
        ->where('preview.rows.9.reasons', ['Jenis tidak dikenal. Pilih salah satu: Barang, Jasa.'])
        ->where('preview.rows.10.reasons', ['Lacak stok harus Ya atau Tidak.'])
        ->where('preview.rows.11.status', 'new')
        ->where('preview.rows.12', ['row' => 14, 'status' => 'error', 'name' => 'Barcode Ganda B', 'code' => null, 'reasons' => ['Barcode DUP-1 sudah ada di baris 13.']])
        ->where('preview.rows.13.reasons', ['Kode 1–64 karakter yang bisa dicetak.']));
})->group('T-IMP-01');

test('A-IMP-02 turning Lacak stok off is refused while a balance exists (BR-109), and allowed at zero', function () {
    importActor();
    $company = Company::factory()->create();
    $busy = Product::factory()->create(['code' => 'TNR-01', 'name' => 'Toner Contoh', 'track_stock' => true]);
    $idle = Product::factory()->create(['code' => 'TNR-02', 'name' => 'Toner Kosong', 'track_stock' => true]);
    DB::table('stock_balances')->insert(['company_id' => $company->id, 'product_id' => $busy->id, 'quantity' => 3]);

    $token = importTokenOf(importPreview('products', [
        ['Kode barang' => 'TNR-01', 'Lacak stok' => 'Tidak'],
        ['Kode barang' => 'TNR-02', 'Lacak stok' => 'Tidak'],
    ]));
    $this->get("/imports?token={$token}")->assertInertia(fn ($page) => $page
        ->where('preview.rows.0.reasons', ["Lacak stok tidak bisa dimatikan: stok Toner Contoh masih 3 di {$company->legal_name}."])
        ->where('preview.rows.1.status', 'updated'));

    $this->post("/imports/{$token}/apply")->assertSessionHasNoErrors();
    expect($busy->fresh()->track_stock)->toBeTrue()->and($idle->fresh()->track_stock)->toBeFalse();
})->group('T-IMP-01');

test('A-IMP-02 text starting with = + - or @ stays text and a formula cell is never calculated', function () {
    importActor();

    $token = importTokenOf(importPreview('clients', [
        ['Nama' => '=Dinas Rumus', 'Telepon' => '+62 274 000', 'Catatan' => '-catatan'],
        ['Nama' => '+Dinas Plus'], ['Nama' => '-Dinas Minus'], ['Nama' => '@Dinas At'],
    ]));
    $this->post("/imports/{$token}/apply")->assertSessionHasNoErrors();
    expect(Client::query()->orderBy('id')->pluck('name')->all())->toBe(['=Dinas Rumus', '+Dinas Plus', '-Dinas Minus', '@Dinas At'])
        ->and(Client::query()->orderBy('id')->first()->only(['phone', 'notes']))->toBe(['phone' => '+62 274 000', 'notes' => '-catatan']);

    // A real formula cell in the Nama column: the value of the formula never reaches the data.
    $bytes = Xlsx::rows([importHeaders('clients'), [['formula' => '1+1']], ['Klien Aman']]);
    $response = $this->post('/imports/preview', ['kind' => 'clients', 'file' => Xlsx::uploadBytes($bytes, 'rumus.xlsx')]);
    $this->post('/imports/'.importTokenOf($response).'/apply')->assertSessionHasNoErrors();
    expect(Client::query()->where('name', '2')->exists())->toBeFalse()
        ->and(Client::query()->where('name', 'Klien Aman')->exists())->toBeTrue();
})->group('T-IMP-01');

// ---------- A-IMP-03 apply ----------

test('A-IMP-03 apply creates and updates clients, skips error rows, writes one activity summary and shows the result', function () {
    $admin = importActor();
    $existing = Client::factory()->create(['name' => 'Dinas Pendidikan Contoh', 'city' => 'Yogyakarta', 'phone' => '0274-111', 'kind' => 'instansi']);
    $token = importTokenOf(importPreview('clients', [
        ['Nama' => 'SMA Negeri 2 Contoh', 'Jenis' => 'Sekolah', 'Alamat' => 'Jl. Contoh No. 2', 'Kota' => 'Sleman', 'NPWP' => '01.234.567.8-901.000',
            'Telepon' => '+62 812-0000-0001', 'Email' => 'info@contoh.test', 'Catatan' => '=Bukan rumus'],
        ['Nama' => '  dinas   pendidikan contoh ', 'Kota' => 'Bantul'],
        ['Nama' => 'Klien NPWP Salah', 'NPWP' => '123'],
    ]));

    $this->post("/imports/{$token}/apply")->assertSessionHasNoErrors()->assertRedirect("/imports?token={$token}")
        ->assertSessionHas('inertia.flash_data.toast.message', 'Impor selesai: 1 baru, 1 diperbarui.');

    expect(Client::query()->count())->toBe(2)->and(Client::query()->where('name', 'Klien NPWP Salah')->exists())->toBeFalse()
        ->and(Client::query()->where('name', 'SMA Negeri 2 Contoh')->first()->only(['kind', 'address', 'city', 'npwp', 'phone', 'email', 'notes', 'is_active', 'version']))
        ->toBe(['kind' => 'sekolah', 'address' => 'Jl. Contoh No. 2', 'city' => 'Sleman', 'npwp' => '012345678901000', 'phone' => '+62 812-0000-0001',
            'email' => 'info@contoh.test', 'notes' => '=Bukan rumus', 'is_active' => true, 'version' => 1])
        // The empty cells of the updated row keep what is stored.
        ->and($existing->fresh()->only(['name', 'city', 'phone', 'kind', 'version']))
        ->toBe(['name' => 'Dinas Pendidikan Contoh', 'city' => 'Bantul', 'phone' => '0274-111', 'kind' => 'instansi', 'version' => 2]);

    // One summary for the whole apply, no entry per record.
    $entry = ActivityLog::query()->where('action', 'A-IMP-03')->sole();
    expect($entry->user_id)->toBe($admin->id)->and($entry->company_id)->toBeNull()
        ->and($entry->changes)->toMatchArray(['kind' => [null, 'clients'], 'created' => [null, 1], 'updated' => [null, 1], 'skipped' => [null, 1]])
        ->and(ActivityLog::query()->whereIn('action', ['A-MD-01', 'A-MD-02'])->count())->toBe(0)
        ->and(DB::table('import_previews')->where('token', $token)->value('applied_at'))->not->toBeNull();

    $this->get("/imports?token={$token}")->assertInertia(fn ($page) => $page
        ->where('preview.applied', true)->where('preview.result', ['created' => 1, 'updated' => 1, 'skipped' => 1]));
})->group('T-IMP-01');

test('A-IMP-03 products are created with generated codes, several barcodes and integer prices; an update fills only what the file gives', function () {
    importActor();
    $paper = Product::factory()->create(['code' => 'KRT-01', 'name' => 'Kertas A4 80 g', 'unit' => 'rim', 'default_price' => 50000, 'track_stock' => false]);
    $paper->barcodes()->create(['barcode' => '111']);
    $pen = Product::factory()->create(['code' => 'ATK-02', 'name' => 'Pulpen Hitam', 'default_price' => 2500]);
    $seq = (int) DB::selectOne('select last_value from product_code_seq')->last_value;

    $token = importTokenOf(importPreview('products', [
        ['Nama' => 'Spidol Permanen', 'Jenis' => 'Barang', 'Satuan' => 'pcs', 'Harga jual' => 8500, 'Barcode' => '8991234500011; 8991234500028',
            'Spesifikasi' => 'Hitam, tahan air', 'Lacak stok' => 'Ya'],
        ['Kode barang' => 'krt-01', 'Nama' => 'Kertas A4 80 gsm', 'Harga jual' => 52500, 'Barcode' => '222'],
        ['Nama' => ' pulpen  hitam ', 'Harga jual' => 3000],
        ['Nama' => 'Kabel LAN 5 m', 'Satuan' => 'pcs', 'Harga jual' => 35000, 'Barcode' => 8991234500035],
        ['Nama' => 'Jasa Pasang CCTV', 'Jenis' => 'Jasa', 'Satuan' => 'paket', 'Harga jual' => 250000],
        ['Nama' => 'Harga Pecahan', 'Satuan' => 'pcs', 'Harga jual' => '12.5'],
    ]));
    // Previewing draws no code from the sequence.
    expect((int) DB::selectOne('select last_value from product_code_seq')->last_value)->toBe($seq);

    $this->post("/imports/{$token}/apply")->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.toast.message', 'Impor selesai: 3 baru, 2 diperbarui.');

    $created = Product::query()->whereIn('name', ['Spidol Permanen', 'Kabel LAN 5 m', 'Jasa Pasang CCTV'])->orderBy('id')->get()->keyBy('name');
    foreach ($created->pluck('code') as $code) {
        expect($code)->toMatch('/^P\d{6}$/');
    }
    expect(Product::query()->count())->toBe(5)->and(Product::query()->where('name', 'Harga Pecahan')->exists())->toBeFalse()
        ->and($created->pluck('code')->unique())->toHaveCount(3)
        ->and($created['Spidol Permanen']->only(['kind', 'unit', 'default_price', 'specification', 'track_stock', 'is_active']))
        ->toBe(['kind' => 'goods', 'unit' => 'pcs', 'default_price' => 8500, 'specification' => 'Hitam, tahan air', 'track_stock' => true, 'is_active' => true])
        ->and($created['Spidol Permanen']->barcodes()->pluck('barcode')->all())->toBe(['8991234500011', '8991234500028'])
        // An empty Jenis is Barang and an empty Lacak stok follows the product form: goods track stock, a service does not.
        ->and($created['Kabel LAN 5 m']->only(['kind', 'track_stock']))->toBe(['kind' => 'goods', 'track_stock' => true])
        ->and($created['Kabel LAN 5 m']->barcodes()->pluck('barcode')->all())->toBe(['8991234500035'])
        ->and($created['Jasa Pasang CCTV']->only(['kind', 'unit', 'default_price', 'track_stock']))->toBe(['kind' => 'service', 'unit' => 'paket', 'default_price' => 250000, 'track_stock' => false])
        // Matched by code in any case: filled cells change, empty cells keep, barcodes are added and never removed.
        ->and($paper->fresh()->only(['code', 'name', 'unit', 'default_price', 'track_stock', 'version']))
        ->toBe(['code' => 'KRT-01', 'name' => 'Kertas A4 80 gsm', 'unit' => 'rim', 'default_price' => 52500, 'track_stock' => false, 'version' => 2])
        ->and($paper->barcodes()->pluck('barcode')->all())->toBe(['111', '222'])
        ->and($pen->fresh()->only(['code', 'name', 'default_price', 'version']))->toBe(['code' => 'ATK-02', 'name' => 'Pulpen Hitam', 'default_price' => 3000, 'version' => 2]);

    $entry = ActivityLog::query()->where('action', 'A-IMP-03')->sole();
    expect($entry->changes)->toMatchArray(['kind' => [null, 'products'], 'created' => [null, 3], 'updated' => [null, 2], 'skipped' => [null, 1]])
        ->and(ActivityLog::query()->whereIn('action', ['A-MD-07', 'A-MD-10'])->count())->toBe(0);
})->group('T-IMP-01');

test('A-IMP-03 apply is one transaction: a failure in the middle leaves nothing and the preview stays usable', function () {
    importActor();
    $token = importTokenOf(importPreview('clients', [['Nama' => 'Klien Satu'], ['Nama' => 'Klien Dua'], ['Nama' => 'Boom Klien'], ['Nama' => 'Klien Empat']]));
    // A database fault on the third row, whatever way the code writes it.
    DB::unprepared(<<<'SQL'
        create function import_test_boom() returns trigger language plpgsql as $$
        begin
            if new.name = 'Boom Klien' then raise exception 'injected failure'; end if;
            return new;
        end $$;
        create trigger import_test_boom before insert on clients for each row execute function import_test_boom();
        SQL);
    $before = importBusinessCounts();

    $this->post("/imports/{$token}/apply");

    expect(importBusinessCounts())->toBe($before)->and(Client::query()->count())->toBe(0)
        ->and(ActivityLog::query()->where('action', 'A-IMP-03')->exists())->toBeFalse()
        ->and(DB::table('import_previews')->where('token', $token)->value('applied_at'))->toBeNull();

    // The fault is gone: the same preview applies, all rows at once.
    DB::unprepared('drop trigger import_test_boom on clients; drop function import_test_boom();');
    $this->post("/imports/{$token}/apply")->assertSessionHasNoErrors()->assertSessionHas('inertia.flash_data.toast.message', 'Impor selesai: 4 baru, 0 diperbarui.');
    expect(Client::query()->count())->toBe(4)->and(ActivityLog::query()->where('action', 'A-IMP-03')->count())->toBe(1);
})->group('T-IMP-01');

test('A-IMP-03 re-applying the same preview or the same file creates nothing new', function () {
    importActor();
    Product::factory()->create(['code' => 'KRT-01', 'name' => 'Kertas A4 80 g', 'default_price' => 50000]);
    $rows = [
        ['Nama' => 'Spidol Permanen', 'Jenis' => 'Barang', 'Satuan' => 'pcs', 'Harga jual' => 8500, 'Barcode' => '8991234500011;8991234500028'],
        ['Kode barang' => 'KRT-01', 'Harga jual' => 52500, 'Barcode' => '222'],
    ];
    $token = importTokenOf(importPreview('products', $rows));

    $this->post("/imports/{$token}/apply")->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.toast.message', 'Impor selesai: 1 baru, 1 diperbarui.');
    $after = importBusinessCounts();
    $spidol = Product::query()->where('name', 'Spidol Permanen')->first();
    $versions = Product::query()->orderBy('id')->pluck('version', 'code')->all();

    // The same preview again: the first result, nothing more, and no second summary.
    $this->post("/imports/{$token}/apply")->assertSessionHasNoErrors()->assertRedirect("/imports?token={$token}")
        ->assertSessionHas('inertia.flash_data.toast.message', 'Impor selesai: 1 baru, 1 diperbarui.');
    expect(importBusinessCounts())->toBe($after)->and(ActivityLog::query()->where('action', 'A-IMP-03')->count())->toBe(1);

    // The same file again is a new preview that finds every row in the data: nothing is created or changed.
    $second = importTokenOf(importPreview('products', $rows));
    expect($second)->not->toBe($token);
    $this->get("/imports?token={$second}")->assertInertia(fn ($page) => $page
        ->where('preview.counts', ['created' => 0, 'updated' => 2, 'errors' => 0])->where('preview.applied', false));
    $this->post("/imports/{$second}/apply")->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.toast.message', 'Impor selesai: 0 baru, 2 diperbarui.');

    expect(Arr::except(importBusinessCounts(), 'activity_log'))->toBe(Arr::except($after, 'activity_log'))
        ->and(Product::query()->count())->toBe(2)->and(ProductBarcode::query()->count())->toBe(3)
        ->and(Product::query()->orderBy('id')->pluck('version', 'code')->all())->toBe($versions)
        ->and($spidol->fresh()->code)->toBe($spidol->code)
        ->and(ActivityLog::query()->where('action', 'A-IMP-03')->count())->toBe(2);
})->group('T-IMP-01');

test('A-IMP-03 a preview older than 30 minutes is refused and nothing is written; at 29 minutes it still applies', function () {
    importActor();
    $stale = importTokenOf(importPreview('clients', [['Nama' => 'Klien Satu']]));
    $fresh = importTokenOf(importPreview('clients', [['Nama' => 'Klien Dua']]));

    $this->travel(29)->minutes();
    $this->post("/imports/{$fresh}/apply")->assertSessionHasNoErrors()->assertSessionHas('inertia.flash_data.toast.message', 'Impor selesai: 1 baru, 0 diperbarui.');

    $this->travel(2)->minutes();
    $this->post("/imports/{$stale}/apply")->assertSessionHasErrors(['token' => 'Pratinjau kedaluwarsa. Unggah ulang file.']);
    expect(Client::query()->pluck('name')->all())->toBe(['Klien Dua'])
        ->and(ActivityLog::query()->where('action', 'A-IMP-03')->count())->toBe(1)
        ->and(DB::table('import_previews')->where('token', $stale)->value('applied_at'))->toBeNull();
})->group('T-IMP-01');

test('A-IMP-03 opening an expired preview shows no rows and the expired message, an unexpired one still shows them', function () {
    importActor();
    $token = importTokenOf(importPreview('clients', [['Nama' => 'Klien Satu']]));

    $this->travel(29)->minutes();
    $this->get("/imports?token={$token}")->assertInertia(fn ($page) => $page->where('expired', false)->where('preview.counts.created', 1));

    $this->travel(2)->minutes();
    $this->get("/imports?token={$token}")->assertOk()->assertInertia(fn ($page) => $page->component('imports/index')
        ->where('preview', null)->where('expired', true)
        ->where('availability.A-IMP-03', ['visible' => false, 'enabled' => false, 'reason' => null]));
    expect(Client::query()->count())->toBe(0);
})->group('T-IMP-01');

test('A-IMP-03 rows are validated again at apply: a row that turned invalid since the preview is skipped', function () {
    importActor();
    $token = importTokenOf(importPreview('products', [
        ['Nama' => 'Spidol Permanen', 'Jenis' => 'Barang', 'Satuan' => 'pcs', 'Harga jual' => 8500, 'Barcode' => 'ZZ-1'],
        ['Nama' => 'Penghapus', 'Satuan' => 'pcs', 'Harga jual' => 2000],
    ]));
    // Someone gives the barcode to another product between the preview and the apply.
    Product::factory()->create(['name' => 'Pulpen Hitam'])->barcodes()->create(['barcode' => 'ZZ-1']);

    $this->post("/imports/{$token}/apply")->assertSessionHasNoErrors()->assertSessionHas('inertia.flash_data.toast.message', 'Impor selesai: 1 baru, 0 diperbarui.');

    expect(Product::query()->where('name', 'Spidol Permanen')->exists())->toBeFalse()->and(Product::query()->where('name', 'Penghapus')->exists())->toBeTrue()
        ->and(ActivityLog::query()->where('action', 'A-IMP-03')->sole()->changes)->toMatchArray(['created' => [null, 1], 'updated' => [null, 0], 'skipped' => [null, 1]]);
})->group('T-IMP-01');

test('A-IMP-03 a preview without a valid row cannot be applied', function () {
    importActor();

    $show = importShow('clients', [['Kota' => 'Tanpa Nama']]);
    $show->assertInertia(fn ($page) => $page->where('preview.counts', ['created' => 0, 'updated' => 0, 'errors' => 1])
        ->where('availability.A-IMP-03', ['visible' => true, 'enabled' => false, 'reason' => 'Tidak ada baris yang valid.']));

    $token = DB::table('import_previews')->value('token');
    $this->post("/imports/{$token}/apply")->assertSessionHasErrors(['token' => 'Tidak ada baris yang valid.']);
    expect(ActivityLog::query()->where('action', 'A-IMP-03')->exists())->toBeFalse();
})->group('T-IMP-01');

// ---------- access ----------

test('A-IMP-01 A-IMP-02 A-IMP-03 data.import is required: the owner has it, an admin only with the import toggle', function () {
    $without = User::factory()->admin()->create();
    $with = User::factory()->admin()->create(['can_import' => true]);
    $owner = User::factory()->owner()->create();
    $token = (string) Str::uuid();
    $upload = fn () => ['kind' => 'clients', 'file' => Xlsx::upload(importFile('clients', [['Nama' => 'Klien Uji']]))];
    $call = fn (string $name) => match ($name) {
        'A-IMP-02 page' => $this->get('/imports'),
        'A-IMP-01 template' => $this->get('/imports/templates/clients'),
        'A-IMP-02 preview' => $this->post('/imports/preview', $upload()),
        'A-IMP-03 apply' => $this->post("/imports/{$token}/apply"),
    };
    $names = ['A-IMP-02 page', 'A-IMP-01 template', 'A-IMP-02 preview', 'A-IMP-03 apply'];

    foreach ($names as $name) {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $call($name)->assertRedirect('/login');

        // The import toggle is off by default (Q-16): an admin without it gets 403 everywhere, even for a token that does not exist.
        $this->actingAs($without);
        $call($name)->assertForbidden();
    }

    foreach ([$with, $owner] as $user) {
        $this->actingAs($user);
        $this->get('/imports')->assertOk()->assertInertia(fn ($page) => $page->component('imports/index')->where('preview', null)
            ->where('kinds', ['clients' => 'Klien', 'suppliers' => 'Supplier', 'products' => 'Barang & Jasa']));
        $this->get('/imports/templates/suppliers')->assertOk();
        importAccepted($this->post('/imports/preview', $upload()));
        // A token that does not exist is 404, not 403.
        $this->post("/imports/{$token}/apply")->assertNotFound();
    }
})->group('T-IMP-01');

test('A-IMP-03 a preview token belongs to the user who made it: for anyone else it is 404, also the owner', function () {
    $mine = User::factory()->admin()->create(['can_import' => true]);
    $other = User::factory()->admin()->create(['can_import' => true]);
    $owner = User::factory()->owner()->create();
    $token = importTokenOf($this->actingAs($mine)->post('/imports/preview', ['kind' => 'clients', 'file' => Xlsx::upload(importFile('clients', [['Nama' => 'Klien Satu']]))]));

    foreach ([$other, $owner] as $user) {
        $this->actingAs($user);
        $this->get("/imports?token={$token}")->assertNotFound();
        $this->post("/imports/{$token}/apply")->assertNotFound();
    }
    $this->actingAs($mine);
    foreach (['not-a-token', '1', '../etc', (string) Str::uuid()] as $bad) {
        $this->post("/imports/{$bad}/apply")->assertNotFound();
        $this->get('/imports?token='.rawurlencode($bad))->assertNotFound();
    }
    expect(Client::query()->count())->toBe(0);

    $this->post("/imports/{$token}/apply")->assertSessionHasNoErrors();
    expect(Client::query()->pluck('name')->all())->toBe(['Klien Satu']);
})->group('T-IMP-01');
