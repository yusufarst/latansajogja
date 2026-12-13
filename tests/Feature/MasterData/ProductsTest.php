<?php

use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/* T-PRD-01 Product codes and barcodes (A-MD-07, A-MD-10, BR-107, BR-109). */

beforeEach(function () {
    $this->actingAs(User::factory()->admin([Company::factory()->create()->id])->create());
});

function productPayload(array $overrides = []): array
{
    return ['name' => 'Toner Printer Laser A4', 'kind' => 'goods', 'code' => '', 'unit' => 'pcs', 'default_price' => 450000,
        'specification' => 'Hitam, 2.000 halaman', 'track_stock' => true, 'barcodes' => [], ...$overrides];
}

test('an empty code is generated from the sequence and a given code is unique regardless of case', function () {
    $this->post('/products', productPayload())->assertSessionHasNoErrors();
    $generated = Product::query()->sole();
    expect($generated->code)->toMatch('/^P\d{6}$/')
        ->and(ActivityLog::query()->where('action', 'A-MD-07')->exists())->toBeTrue();

    $this->post('/products', productPayload(['name' => 'Kertas', 'code' => 'krt-01']))->assertSessionHasNoErrors();
    $this->post('/products', productPayload(['name' => 'Kertas lain', 'code' => 'KRT-01']))
        ->assertSessionHasErrors(['code' => 'Kode atau barcode sudah dipakai Kertas.']);
    $this->post('/products', productPayload(['name' => 'Kode buruk', 'code' => "A\tB"]))->assertSessionHasErrors('code');
    $this->post('/products', productPayload(['name' => 'Kode panjang', 'code' => str_repeat('A', 65)]))->assertSessionHasErrors('code');
})->group('T-PRD-01');

test('a generated code skips a value already used as a code or barcode', function () {
    $next = (int) DB::selectOne('select last_value + 1 as v from product_code_seq')->v;
    Product::factory()->create(['code' => sprintf('P%06d', $next)]);

    $this->post('/products', productPayload())->assertSessionHasNoErrors();
    expect(Product::query()->latest('id')->first()->code)->toBe(sprintf('P%06d', $next + 1));
})->group('T-PRD-01');

test('barcodes are kept exactly as scanned after trimming, unique and never another product\'s code', function () {
    $this->post('/products', productPayload(['barcodes' => [' 0012345678905 ', 'abc-01', 'ABC-01']]))->assertSessionHasNoErrors();
    $first = Product::query()->sole();
    expect($first->barcodes()->pluck('barcode')->all())->toBe(['0012345678905', 'abc-01', 'ABC-01']);

    $this->post('/products', productPayload(['name' => 'Lain', 'barcodes' => ['0012345678905']]))
        ->assertSessionHasErrors(['barcodes.0' => 'Kode sudah dipakai Toner Printer Laser A4.']);
    $this->post('/products', productPayload(['name' => 'Lain', 'barcodes' => [strtolower($first->code)]]))->assertSessionHasErrors('barcodes.0');
    $this->post('/products', productPayload(['name' => 'Lain', 'code' => '0012345678905']))->assertSessionHasErrors('code');
    $this->post('/products', productPayload(['name' => 'Lain', 'barcodes' => ['x', 'x']]))->assertSessionHasErrors('barcodes.1');
    $this->post('/products', productPayload(['name' => 'Lain', 'barcodes' => [str_repeat('9', 65)]]))->assertSessionHasErrors('barcodes.0');

    // The database refuses the same, also on a direct write.
    $other = Product::factory()->create();
    expect(fn () => DB::transaction(fn () => ProductBarcode::query()->create(['product_id' => $other->id, 'barcode' => $first->code])))->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => $other->forceFill(['code' => '0012345678905'])->save()))->toThrow(QueryException::class);
})->group('T-PRD-01');

test('an update replaces the barcode list, checks the version and keeps integer prices of at least zero', function () {
    $this->post('/products', productPayload(['barcodes' => ['111', '222']]));
    $product = Product::query()->sole();

    $this->patch("/products/{$product->id}", productPayload(['code' => $product->code, 'barcodes' => ['222', '333'], 'version' => 1]))->assertSessionHasNoErrors();
    expect($product->barcodes()->pluck('barcode')->all())->toBe(['222', '333'])->and($product->fresh()->version)->toBe(2);

    $this->patch("/products/{$product->id}", productPayload(['name' => 'Basi', 'version' => 1]))->assertSessionHas('inertia.flash_data.toast.code', 'STALE_VERSION');
    $this->patch("/products/{$product->id}", productPayload(['default_price' => -1, 'version' => 2]))->assertSessionHasErrors('default_price');
    $this->patch("/products/{$product->id}", productPayload(['default_price' => '12.5', 'version' => 2]))->assertSessionHasErrors('default_price');
    $this->patch("/products/{$product->id}", productPayload(['code' => '', 'version' => 2]))->assertSessionHasNoErrors();
    expect($product->fresh()->code)->toBe($product->code);
})->group('T-PRD-01');

test('a service cannot track stock and tracking turns off while no balance exists', function () {
    $this->post('/products', productPayload(['kind' => 'service', 'unit' => 'paket', 'track_stock' => true]))->assertSessionHasErrors('track_stock');

    $this->post('/products', productPayload());
    $product = Product::query()->sole();
    $this->patch("/products/{$product->id}", productPayload(['code' => $product->code, 'track_stock' => false, 'version' => 1]))->assertSessionHasNoErrors();
    expect($product->fresh()->track_stock)->toBeFalse();

    // A non-zero balance (written directly; the ledger is tested in T-STK-01).
    $company = Company::query()->first();
    DB::table('stock_balances')->insert(['company_id' => $company->id, 'product_id' => $product->id, 'quantity' => 3]);
    $this->patch("/products/{$product->id}", productPayload(['code' => $product->code, 'track_stock' => true, 'version' => 2]))->assertSessionHasNoErrors();
    $this->patch("/products/{$product->id}", productPayload(['code' => $product->code, 'track_stock' => false, 'version' => 3]))
        ->assertSessionHasErrors(['track_stock' => "Lacak stok tidak bisa dimatikan: stok Toner Printer Laser A4 masih 3 di {$company->legal_name}."]);
})->group('T-PRD-01');

test('JOGJA-DEF-010 the Lacak stok refusal names another company and its quantity only to a user who sees that company', function () {
    $this->post('/products', productPayload());
    $product = Product::query()->sole();
    $theirs = Company::factory()->create(['legal_name' => 'CV Perusahaan Lain Contoh']);
    DB::table('stock_balances')->insert(['company_id' => $theirs->id, 'product_id' => $product->id, 'quantity' => 7]);

    $this->patch("/products/{$product->id}", productPayload(['code' => $product->code, 'track_stock' => false, 'version' => 1]))
        ->assertSessionHasErrors(['track_stock' => 'Lacak stok tidak bisa dimatikan: stok Toner Printer Laser A4 masih ada di perusahaan lain.']);
    expect(json_encode(session('errors')->getBag('default')->all()))->not->toContain('Perusahaan Lain')->not->toContain('7');
    expect($product->fresh()->track_stock)->toBeTrue();

    $this->actingAs(User::factory()->owner()->create());
    $this->patch("/products/{$product->id}", productPayload(['code' => $product->code, 'track_stock' => false, 'version' => 1]))
        ->assertSessionHasErrors(['track_stock' => 'Lacak stok tidak bisa dimatikan: stok Toner Printer Laser A4 masih 7 di CV Perusahaan Lain Contoh.']);
})->group('T-PRD-01');

test('Tautkan ke barang adds an unknown scanned code and refuses one in use', function () {
    $product = Product::factory()->create(['name' => 'Pulpen Hitam']);
    $other = Product::factory()->create(['name' => 'Spidol', 'code' => 'SPD-1']);

    $this->postJson("/products/{$product->id}/barcodes", ['code' => ' 0099887766 '])
        ->assertCreated()->assertJsonPath('message', 'Barcode 0099887766 ditautkan ke Pulpen Hitam.')
        ->assertJsonPath('product.barcodes', ['0099887766']);
    expect($product->fresh()->version)->toBe(2)->and(ActivityLog::query()->where('action', 'A-MD-10')->exists())->toBeTrue();

    $this->postJson("/products/{$other->id}/barcodes", ['code' => '0099887766'])->assertStatus(422)->assertJsonPath('errors.code.0', 'Kode sudah dipakai Pulpen Hitam.');
    $this->postJson("/products/{$product->id}/barcodes", ['code' => 'spd-1'])->assertStatus(422)->assertJsonPath('errors.code.0', 'Kode sudah dipakai Spidol.');

    $other->forceFill(['is_active' => false])->save();
    $this->postJson("/products/{$other->id}/barcodes", ['code' => 'BARU-1'])->assertStatus(422)->assertJsonPath('errors.code.0', 'Spidol nonaktif.');
})->group('T-PRD-01');

test('a scan looks up the exact barcode, then the exact code, never a fuzzy match; typed text lists active candidates', function () {
    $product = Product::factory()->create(['name' => 'Kertas A4 80 g', 'code' => 'P000101']);
    $product->barcodes()->create(['barcode' => '0012345678905']);
    Product::factory()->create(['name' => 'Kertas F4 nonaktif', 'is_active' => false]);

    $this->getJson('/products/lookup?code=0012345678905')->assertOk()->assertJsonPath('match.id', $product->id);
    $this->getJson('/products/lookup?code=p000101')->assertJsonPath('match.id', $product->id);
    $this->getJson('/products/lookup?code=12345678905')->assertJsonPath('match', null);
    $this->getJson('/products/lookup?code=P00010')->assertJsonPath('match', null);

    $this->getJson('/products/lookup?q=kertas')->assertJsonCount(1, 'results')->assertJsonPath('results.0.name', 'Kertas A4 80 g');
    $this->getJson('/products/lookup?q=k')->assertStatus(422);
})->group('T-PRD-01');

test('deactivated products leave the list and lookups by text but keep their data', function () {
    $product = Product::factory()->create(['name' => 'Map Plastik']);

    $this->post("/products/{$product->id}/deactivate")->assertSessionHas('inertia.flash_data.toast.message', 'Barang dinonaktifkan.');
    $this->get('/products')->assertInertia(fn ($page) => $page->where('products.meta.total', 0));
    $this->getJson('/products/lookup?q=map')->assertJsonCount(0, 'results');
    $this->getJson("/products/lookup?code={$product->code}")->assertJsonPath('match.is_active', false);
    $this->post("/products/{$product->id}/activate")->assertSessionHas('inertia.flash_data.toast.message', 'Barang diaktifkan.');
    $this->get('/products')->assertInertia(fn ($page) => $page->where('products.meta.total', 1));
})->group('T-MD-01');
