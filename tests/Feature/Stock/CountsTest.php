<?php

use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\Product;
use App\Models\StockRecord;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Support\StockChecks;

/*
 * T-STK-05 *Hitung stok* (S-47, A-STK-04 to A-STK-07 and A-STK-09; BR-106): the count that hides the system quantity,
 * saves each line itself, is reviewed without writing anything and posts only the difference to the stock of the
 * moment of posting. The parallel-posting race is in tests/Concurrency.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->company = Company::factory()->create(['code' => 'C001', 'legal_name' => 'CV Contoh C001', 'city' => 'Yogyakarta']);
    $this->paper = Product::factory()->create(['name' => 'Kertas A4 80 g', 'unit' => 'rim', 'kind' => 'goods', 'track_stock' => true]);
    $this->pen = Product::factory()->create(['name' => 'Pulpen Hitam', 'unit' => 'pcs', 'kind' => 'goods', 'track_stock' => true]);
    $this->toner = Product::factory()->create(['name' => 'Toner Printer', 'unit' => 'pcs', 'kind' => 'goods', 'track_stock' => true]);
    $this->owner = User::factory()->owner()->create();
    $this->actingAs($this->owner);
});

/** @param  array<string, mixed>  $overrides */
function startCount(array $overrides = []): StockRecord
{
    test()->post('/stock/counts', [
        'company_id' => test()->company->id, 'scope' => 'all', 'client_uuid' => (string) Str::uuid(), ...$overrides,
    ])->assertSessionHasNoErrors();

    return StockRecord::query()->where('type', 'count')->orderByDesc('id')->firstOrFail();
}

function countLine(StockRecord $count, Product $product, ?string $total): TestResponse
{
    return test()->putJson("/stock/counts/{$count->id}/lines/{$product->id}", ['counted_quantity' => $total]);
}

function postCount(StockRecord $count, ?int $version = null): TestResponse
{
    return test()->post("/stock/counts/{$count->id}/post", ['version' => $version ?? $count->fresh()->version]);
}

test('Mulai hitung creates a draft count without a number, for all products or for the chosen ones, and logs it', function () {
    $all = startCount(['client_uuid' => $uuid = (string) Str::uuid()]);
    expect($all->status)->toBe('draft')->and($all->scope)->toBe('all')->and($all->number)->toBeNull()->and($all->sequence)->toBeNull()
        ->and($all->client_uuid)->toBe($uuid)->and($all->created_by)->toBe($this->owner->id)->and($all->lines()->count())->toBe(0);
    expect(session('inertia.flash_data.toast.message'))->toBe('Hitung stok dimulai. Pindai barang di rak.');

    $selected = startCount(['scope' => 'selected', 'product_ids' => [$this->pen->id, $this->paper->id]]);
    expect($selected->scope)->toBe('selected')
        ->and($selected->lines()->orderBy('position')->pluck('product_id')->all())->toBe([$this->pen->id, $this->paper->id])
        ->and($selected->lines()->whereNotNull('counted_quantity')->count())->toBe(0);
    expect(ActivityLog::query()->where('action', 'A-STK-04')->count())->toBe(2)
        ->and(DB::table('number_sequences')->where('number_code', 'SO')->count())->toBe(0);
})->group('T-STK-05');

test('Mulai hitung checks its input and a repeated client_uuid opens the same count', function () {
    $uuid = (string) Str::uuid();
    $first = startCount(['client_uuid' => $uuid]);
    $this->post('/stock/counts', ['company_id' => $this->company->id, 'scope' => 'all', 'client_uuid' => $uuid])
        ->assertRedirect("/stock/counts/{$first->id}");
    expect(StockRecord::query()->where('type', 'count')->count())->toBe(1);
    foreach ([['scope' => 'selected', 'product_ids' => [$this->pen->id]], ['company_id' => Company::factory()->create()->id]] as $change) {
        $this->postJson('/stock/counts', ['company_id' => $this->company->id, 'scope' => 'all', 'client_uuid' => $uuid, ...$change])
            ->assertStatus(409)->assertJsonPath('error.code', 'IDEMPOTENCY_MISMATCH');
    }

    $untracked = Product::factory()->create(['name' => 'Map Plastik', 'kind' => 'goods', 'track_stock' => false]);
    $service = Product::factory()->service()->create(['name' => 'Jasa Pasang']);
    $base = ['company_id' => $this->company->id, 'client_uuid' => (string) Str::uuid()];
    $this->post('/stock/counts', [...$base, 'scope' => 'selected'])->assertSessionHasErrors(['product_ids' => 'Pilih minimal satu barang untuk dihitung.']);
    $this->post('/stock/counts', [...$base, 'scope' => 'selected', 'product_ids' => []])->assertSessionHasErrors('product_ids');
    $this->post('/stock/counts', [...$base, 'scope' => 'selected', 'product_ids' => [$untracked->id]])->assertSessionHasErrors(['product_ids.0' => 'Map Plastik tidak dilacak stoknya.']);
    $this->post('/stock/counts', [...$base, 'scope' => 'selected', 'product_ids' => [$service->id]])->assertSessionHasErrors('product_ids.0');
    $this->post('/stock/counts', [...$base, 'scope' => 'selected', 'product_ids' => [$this->pen->id, $this->pen->id]])->assertSessionHasErrors('product_ids.1');
    $this->post('/stock/counts', [...$base, 'scope' => 'all', 'product_ids' => [$this->pen->id]])->assertSessionHasErrors('product_ids');
    $this->post('/stock/counts', [...$base, 'scope' => 'everything'])->assertSessionHasErrors('scope');
    $this->post('/stock/counts', ['company_id' => $this->company->id, 'scope' => 'all'])->assertSessionHasErrors('client_uuid');
    expect(StockRecord::query()->where('type', 'count')->count())->toBe(1);
})->group('T-STK-05');

test('the count screen never receives a system quantity and lists what is counted, in scope and not yet counted', function () {
    StockChecks::stock($this->company, $this->pen, '48', 4_000);
    StockChecks::stock($this->company, $this->paper, '10', 58_000);
    $count = startCount();
    countLine($count, $this->pen, '47')->assertOk();

    $page = $this->get("/stock/counts/{$count->id}")->assertOk();
    $page->assertInertia(fn (AssertableInertia $p) => $p->component('stock/counts/show')
        ->where('record.id', $count->id)->where('record.company.code', 'C001')->where('record.scope', 'all')->where('record.scope_label', 'Semua barang')
        ->where('record.started_by', $this->owner->name)
        ->has('products', 3)->where('productTotal', 3)
        ->where('counted', [['product_id' => $this->pen->id, 'quantity' => '47.000']]));
    // BR-106: nothing in the props of the count screen carries the system quantity.
    expect($page->viewData('page')['props'])->not->toHaveKey('system')
        ->and(json_encode($page->viewData('page')['props']))->not->toContain('system')->not->toContain('48.000');

    $selected = startCount(['scope' => 'selected', 'product_ids' => [$this->paper->id]]);
    $this->get("/stock/counts/{$selected->id}")->assertInertia(fn (AssertableInertia $p) => $p->has('products', 1)->where('productTotal', 1)->where('counted', []));
})->group('T-STK-05');

test('Simpan hitungan stores the total and, the first time only, the system quantity of that moment', function () {
    StockChecks::stock($this->company, $this->pen, '10', 4_000);
    $count = startCount();

    $saved = countLine($count, $this->pen, '9')->assertOk()->assertJsonPath('counted', '9.000')->assertJsonPath('counted_lines', 1)->json();
    $line = $count->lines()->sole();
    expect((string) $line->counted_quantity)->toBe('9.000')->and((string) $line->system_quantity)->toBe('10.000')
        ->and($line->counted_by)->toBe($this->owner->id)->and($count->fresh()->version)->toBe($saved['version']);

    // Stock moves; the line keeps the system quantity of its first count (BR-106) and a recount only changes the total.
    StockChecks::issue($this->company, [['product_id' => $this->pen->id, 'quantity' => '2']])->assertSessionHasNoErrors();
    countLine($count, $this->pen, '8.5')->assertOk()->assertJsonPath('counted', '8.500');
    $line = $count->lines()->sole()->fresh();
    expect((string) $line->counted_quantity)->toBe('8.500')->and((string) $line->system_quantity)->toBe('10.000');

    // The same total again changes nothing, not even the version.
    $version = $count->fresh()->version;
    countLine($count, $this->pen, '8.5')->assertOk();
    expect($count->fresh()->version)->toBe($version);
    // Zero is a count.
    countLine($count, $this->pen, '0')->assertOk()->assertJsonPath('counted', '0.000');
    expect((string) $count->lines()->sole()->counted_quantity)->toBe('0.000')->and($count->lines()->sole()->counted_quantity)->not->toBeNull();
})->group('T-STK-05', 'T-SCAN-02');

test('a total can be taken back to Belum dihitung, and a product outside the count or not countable is refused', function () {
    StockChecks::stock($this->company, $this->pen, '10', 4_000);
    $all = startCount();
    countLine($all, $this->pen, '4')->assertOk();
    countLine($all, $this->pen, null)->assertOk()->assertJsonPath('counted', null)->assertJsonPath('counted_lines', 0);
    expect($all->lines()->count())->toBe(0);
    countLine($all, $this->pen, null)->assertOk();

    $selected = startCount(['scope' => 'selected', 'product_ids' => [$this->pen->id]]);
    countLine($selected, $this->pen, '4')->assertOk();
    countLine($selected, $this->pen, null)->assertOk();
    $line = $selected->lines()->sole();
    expect($line->counted_quantity)->toBeNull()->and($line->system_quantity)->toBeNull()->and($line->counted_at)->toBeNull();
    countLine($selected, $this->paper, '1')->assertStatus(422)->assertJsonValidationErrors(['product' => 'Kertas A4 80 g tidak termasuk hitungan ini.']);

    $service = Product::factory()->service()->create(['name' => 'Jasa Pasang']);
    $untracked = Product::factory()->create(['name' => 'Map Plastik', 'kind' => 'goods', 'track_stock' => false]);
    countLine($all, $service, '1')->assertStatus(422)->assertJsonValidationErrors(['product' => 'Jasa Pasang adalah jasa, bukan barang stok.']);
    countLine($all, $untracked, '1')->assertStatus(422)->assertJsonValidationErrors(['product' => 'Map Plastik tidak dilacak stoknya.']);
    foreach (['-1', '1,5', '1.2345', 'abc'] as $bad) {
        countLine($all, $this->pen, $bad)->assertStatus(422)->assertJsonValidationErrors('counted_quantity');
    }
    $this->putJson("/stock/counts/{$all->id}/lines/{$this->pen->id}", [])->assertStatus(422);
    expect($all->lines()->count())->toBe(0);
})->group('T-STK-05');

test('the BR-106 example: counted 9 of 10, 2 go out meanwhile, posting adjusts the current stock by -1 to 7', function () {
    StockChecks::stock($this->company, $this->paper, '10', 58_000);
    $count = startCount();
    countLine($count, $this->paper, '9')->assertOk();
    StockChecks::issue($this->company, [['product_id' => $this->paper->id, 'quantity' => '2']])->assertSessionHasNoErrors();
    expect(StockChecks::balance($this->company, $this->paper)->quantity)->toBe('8.000');

    postCount($count)->assertSessionHasNoErrors()->assertRedirect('/stock/counts?company='.$this->company->id)
        ->assertSessionHas('inertia.flash_data.countResult.record.number', 'SO-C001-2026-0001')
        ->assertSessionHas('inertia.flash_data.countResult.message', 'Hitung stok SO-C001-2026-0001 diposting.');
    $posted = $count->fresh();
    expect($posted->status)->toBe('posted')->and($posted->number)->toBe('SO-C001-2026-0001')->and($posted->sequence)->toBe(1)
        ->and($posted->period_key)->toBe('2026')->and($posted->record_date->toDateString())->toBe('2026-06-10')
        ->and($posted->posted_by)->toBe($this->owner->id)->and($posted->posted_at)->not->toBeNull();
    $movement = DB::table('stock_movements')->where('kind', 'count')->sole();
    // Removed at the moving average of the stock then: 8 rim worth 464.000 → 58.000 each.
    expect($movement->quantity)->toBe('-1.000')->and($movement->value)->toBe(-58_000)->and($movement->stock_record_line_id)->toBe($posted->lines()->sole()->id)
        ->and(StockChecks::balance($this->company, $this->paper)->quantity)->toBe('7.000')
        ->and(ActivityLog::query()->where('action', 'A-STK-06')->sole()->subject_id)->toBe($posted->id);
    StockChecks::ledgerBalanced();
})->group('T-STK-05');

test('a higher count adds stock at the last cost, and lines that equal their system quantity or are uncounted move nothing', function () {
    StockChecks::stock($this->company, $this->pen, '46', 3_500);
    StockChecks::stock($this->company, $this->paper, '10', 58_000);
    StockChecks::stock($this->company, $this->toner, '2', 450_000);
    $count = startCount();
    countLine($count, $this->pen, '48')->assertOk();
    countLine($count, $this->paper, '10')->assertOk();

    postCount($count)->assertSessionHasNoErrors();
    expect(DB::table('stock_movements')->where('kind', 'count')->count())->toBe(1);
    $movement = DB::table('stock_movements')->where('kind', 'count')->sole();
    expect($movement->quantity)->toBe('2.000')->and($movement->value)->toBe(7_000)
        ->and(StockChecks::balance($this->company, $this->pen)->quantity)->toBe('48.000')
        ->and(StockChecks::balance($this->company, $this->paper)->quantity)->toBe('10.000')
        ->and(StockChecks::balance($this->company, $this->toner)->quantity)->toBe('2.000');
    StockChecks::ledgerBalanced();
})->group('T-STK-05');

test('Tinjau selisih shows the differences without writing, the value only for purchases.manage, and waits for a counted line', function () {
    StockChecks::stock($this->company, $this->pen, '46', 3_500);
    StockChecks::stock($this->company, $this->paper, '10', 58_000);
    StockChecks::stock($this->company, $this->toner, '2', 450_000);
    $count = startCount();
    $this->get("/stock/counts/{$count->id}/review")->assertRedirect("/stock/counts/{$count->id}")
        ->assertSessionHas('inertia.flash_data.toast.message', 'Pindai atau isi jumlah barang yang dihitung.');

    countLine($count, $this->pen, '48')->assertOk();
    countLine($count, $this->paper, '9')->assertOk();
    countLine($count, $this->toner, '2')->assertOk();
    StockChecks::issue($this->company, [['product_id' => $this->paper->id, 'quantity' => '1']])->assertSessionHasNoErrors();
    $before = [DB::table('stock_movements')->count(), DB::table('stock_records')->count(), $count->fresh()->version];

    $this->get("/stock/counts/{$count->id}/review")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('stock/counts/review')
        ->where('equal', 1)->where('decrease', 1)->where('increase', 1)->where('canSeeCosts', true)
        ->where('lines.0.product.name', 'Pulpen Hitam')->where('lines.0.system', '46.000')->where('lines.0.counted', '48.000')
        ->where('lines.0.difference', '2.000')->where('lines.0.current', '46.000')->where('lines.0.value', 7_000)
        ->where('lines.1.product.name', 'Kertas A4 80 g')->where('lines.1.system', '10.000')->where('lines.1.counted', '9.000')
        ->where('lines.1.difference', '-1.000')->where('lines.1.current', '9.000')->where('lines.1.value', -58_000)
        ->where('totalValue', -51_000)->where('uncounted.total', 0)->has('lines', 2)
        ->where('availability.A-STK-06.enabled', true));
    expect([DB::table('stock_movements')->count(), DB::table('stock_records')->count(), $count->fresh()->version])->toBe($before);

    // Without purchases.manage the value is not sent at all (VR-03).
    $admin = User::factory()->admin([$this->company])->create(['can_purchases' => false, 'can_stock_adjust' => true]);
    $this->actingAs($admin)->get("/stock/counts/{$count->id}/review")->assertInertia(fn (AssertableInertia $p) => $p
        ->where('canSeeCosts', false)->where('totalValue', null)->where('lines.0.value', null)->where('lines.1.value', null));
})->group('T-STK-05');

test('Tinjau selisih names the products that were not counted and tells apart the scopes', function () {
    StockChecks::stock($this->company, $this->pen, '5', 1_000);
    $all = startCount();
    countLine($all, $this->pen, '5')->assertOk();
    $this->get("/stock/counts/{$all->id}/review")->assertInertia(fn (AssertableInertia $p) => $p
        ->where('equal', 1)->has('lines', 0)->where('uncounted.total', 2)->has('uncounted.products', 2)
        ->where('availability.A-STK-06.enabled', true));

    $selected = startCount(['scope' => 'selected', 'product_ids' => [$this->pen->id, $this->paper->id, $this->toner->id]]);
    countLine($selected, $this->pen, '4')->assertOk();
    $this->get("/stock/counts/{$selected->id}/review")->assertInertia(fn (AssertableInertia $p) => $p
        ->where('uncounted.total', 2)->where('uncounted.products.0.name', fn ($name) => in_array($name, ['Kertas A4 80 g', 'Toner Printer'], true)));
})->group('T-STK-05');

test('Posting penyesuaian with differences needs inventory.adjust; without differences inventory.manage is enough', function () {
    StockChecks::stock($this->company, $this->pen, '10', 1_000);
    $admin = User::factory()->admin([$this->company])->create(['can_stock_adjust' => false]);
    $adjuster = User::factory()->admin([$this->company])->create(['can_stock_adjust' => true]);

    $differing = startCount();
    countLine($differing, $this->pen, '8')->assertOk();
    $this->actingAs($admin)->get("/stock/counts/{$differing->id}/review")->assertInertia(fn (AssertableInertia $p) => $p
        ->where('availability.A-STK-06.enabled', false)->where('availability.A-STK-06.visible', true)
        ->where('availability.A-STK-06.reason', 'Ada selisih stok. Posting dilakukan oleh Owner atau Admin Operasional yang diberi izin penyesuaian.'));
    postCount($differing)->assertForbidden();
    expect($differing->fresh()->status)->toBe('draft')->and(StockChecks::balance($this->company, $this->pen)->quantity)->toBe('10.000');

    $equal = startCount();
    countLine($equal, $this->pen, '10')->assertOk();
    $this->actingAs($admin)->get("/stock/counts/{$equal->id}/review")->assertInertia(fn (AssertableInertia $p) => $p->where('availability.A-STK-06.enabled', true));
    postCount($equal)->assertSessionHasNoErrors();
    expect($equal->fresh()->status)->toBe('posted')->and($equal->fresh()->number)->toBe('SO-C001-2026-0001')
        ->and(DB::table('stock_movements')->where('kind', 'count')->count())->toBe(0);

    $this->actingAs($adjuster);
    postCount($differing)->assertSessionHasNoErrors();
    expect(StockChecks::balance($this->company, $this->pen)->quantity)->toBe('8.000')->and($differing->fresh()->number)->toBe('SO-C001-2026-0002');
})->group('T-STK-05');

test('posting needs a counted line, the version the reviewer saw, and a repeat of the same request posts nothing twice', function () {
    StockChecks::stock($this->company, $this->pen, '10', 1_000);
    $count = startCount();
    postCount($count)->assertSessionHasErrors(['count' => 'Pindai atau isi jumlah barang yang dihitung.']);
    $this->post("/stock/counts/{$count->id}/post", [])->assertSessionHasErrors('version');

    countLine($count, $this->pen, '7')->assertOk();
    $seen = $count->fresh()->version;
    // Someone else counts on while the reviewer looks: the version moved, so the posting is refused (409).
    countLine($count, $this->paper, '1')->assertOk();
    $this->postJson("/stock/counts/{$count->id}/post", ['version' => $seen])->assertStatus(409)->assertJsonPath('error.code', 'STALE_VERSION');
    expect($count->fresh()->status)->toBe('draft')->and(DB::table('number_sequences')->where('number_code', 'SO')->count())->toBe(0);

    $current = $count->fresh()->version;
    postCount($count, $current)->assertSessionHasNoErrors();
    // A lost answer is retried with the same version: the same record comes back, nothing is posted twice.
    postCount($count, $current)->assertSessionHasNoErrors()->assertSessionHas('inertia.flash_data.countResult.record.number', 'SO-C001-2026-0001');
    expect(StockRecord::query()->where('type', 'count')->where('status', 'posted')->count())->toBe(1)
        ->and(DB::table('stock_movements')->where('kind', 'count')->count())->toBe(2)
        ->and(StockChecks::balance($this->company, $this->pen)->quantity)->toBe('7.000')
        ->and(ActivityLog::query()->where('action', 'A-STK-06')->count())->toBe(1);
    // A different version of a posted count is a conflict.
    $this->postJson("/stock/counts/{$count->id}/post", ['version' => $current + 5])->assertStatus(409);
    StockChecks::ledgerBalanced();
})->group('T-STK-05');

test('a decrease that the stock of the moment cannot cover is refused with INSUFFICIENT_STOCK and nothing is posted', function () {
    StockChecks::stock($this->company, $this->pen, '10', 1_000);
    $count = startCount();
    countLine($count, $this->pen, '2')->assertOk();
    // 9 go out meanwhile: 1 is left, and the count would take 8 away.
    StockChecks::issue($this->company, [['product_id' => $this->pen->id, 'quantity' => '9']])->assertSessionHasNoErrors();

    postCount($count)->assertRedirect()
        ->assertSessionHas('inertia.flash_data.shortages.0.available', '1.000')
        ->assertSessionHas('inertia.flash_data.shortages.0.needed', '8.000')
        ->assertSessionHas('inertia.flash_data.toast.code', 'INSUFFICIENT_STOCK');
    expect($count->fresh()->status)->toBe('draft')->and($count->fresh()->number)->toBeNull()
        ->and(DB::table('number_sequences')->where('number_code', 'SO')->count())->toBe(0)
        ->and(StockChecks::balance($this->company, $this->pen)->quantity)->toBe('1.000');

    // With Stok boleh minus the same posting goes through.
    $this->company->forceFill(['stock_negative_allowed' => true])->save();
    postCount($count)->assertSessionHasNoErrors();
    expect(StockChecks::balance($this->company, $this->pen)->quantity)->toBe('-7.000');
    StockChecks::ledgerBalanced();
})->group('T-STK-05');

test('a posted count is final: its lines, its totals and its routes refuse every change', function () {
    StockChecks::stock($this->company, $this->pen, '10', 1_000);
    $count = startCount();
    countLine($count, $this->pen, '9')->assertOk();
    postCount($count)->assertSessionHasNoErrors();
    $count = $count->fresh();

    countLine($count, $this->pen, '3')->assertStatus(422)->assertJsonValidationErrors(['count' => 'Hitungan ini sudah diposting atau dihapus.']);
    $this->delete("/stock/counts/{$count->id}")->assertSessionHasErrors('count');
    $this->post("/stock/records/{$count->id}/cancel", ['reason' => 'Salah hitung barang'])->assertNotFound();
    expect((string) $count->lines()->sole()->counted_quantity)->toBe('9.000')->and(StockRecord::query()->whereKey($count->id)->exists())->toBeTrue();
    // The count screen and the review of a posted count lead to its record.
    $this->get("/stock/counts/{$count->id}")->assertRedirect("/stock/records/{$count->id}");
    $this->get("/stock/counts/{$count->id}/review")->assertRedirect("/stock/records/{$count->id}");
    // The database side of finality (the freeze triggers) needs separate transactions: see tests/Concurrency/ParallelStockTest.php.
})->group('T-STK-05');

test('Hapus hitungan removes a count that is still being made with its lines, logs it and leaves the stock alone', function () {
    StockChecks::stock($this->company, $this->pen, '10', 1_000);
    $count = startCount();
    countLine($count, $this->pen, '9')->assertOk();
    $movements = DB::table('stock_movements')->count();

    $this->delete("/stock/counts/{$count->id}")->assertRedirect('/stock/counts?company='.$this->company->id)
        ->assertSessionHas('inertia.flash_data.toast.message', 'Hitungan dihapus.');
    expect(StockRecord::query()->whereKey($count->id)->exists())->toBeFalse()
        ->and(DB::table('stock_record_lines')->where('stock_record_id', $count->id)->count())->toBe(0)
        ->and(DB::table('stock_movements')->count())->toBe($movements)
        ->and(StockChecks::balance($this->company, $this->pen)->quantity)->toBe('10.000');
    $log = ActivityLog::query()->where('action', 'A-STK-07')->sole();
    expect($log->subject_id)->toBe($count->id)->and($log->company_id)->toBe($this->company->id);
    $this->delete("/stock/counts/{$count->id}")->assertNotFound();
})->group('T-STK-05');

test('the list shows the counts being made with who started them, the scope and the progress', function () {
    $other = Company::factory()->create(['code' => 'C002']);
    $mine = startCount();
    countLine($mine, $this->pen, '1')->assertOk();
    $selected = startCount(['scope' => 'selected', 'product_ids' => [$this->pen->id, $this->paper->id]]);
    $this->post('/stock/counts', ['company_id' => $other->id, 'scope' => 'all', 'client_uuid' => (string) Str::uuid()])->assertSessionHasNoErrors();
    $posted = startCount();
    countLine($posted, $this->pen, '0')->assertOk();
    postCount($posted)->assertSessionHasNoErrors();

    $this->get('/stock/counts')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('stock/counts/index')
        ->has('counts', 3)->where('counts.0.company.code', 'C002')->where('counts.0.no', 1)
        ->where('counts.1.id', $selected->id)->where('counts.1.scope', 'selected')->where('counts.1.selected_lines', 2)->where('counts.1.counted_lines', 0)
        ->where('counts.2.id', $mine->id)->where('counts.2.counted_lines', 1)->where('counts.2.started_by', $this->owner->name)
        ->where('scopes', ['all' => 'Semua barang', 'selected' => 'Barang terpilih']));
    $this->get('/stock/counts?company='.$other->id)->assertInertia(fn (AssertableInertia $p) => $p->has('counts', 1)->where('company', $other->id));
})->group('T-STK-05');

test('a count stays inside the company scope: other companies are 404 or 422, and the history lists only posted counts', function () {
    $foreign = Company::factory()->create(['code' => 'C002']);
    $admin = User::factory()->admin([$this->company])->create(['can_stock_adjust' => true]);
    $theirs = (new StockRecord)->forceFill([
        'company_id' => $foreign->id, 'type' => 'count', 'status' => 'draft', 'record_date' => '2026-06-10', 'scope' => 'all',
        'client_uuid' => (string) Str::uuid(),
    ]);
    $theirs->save();

    $this->actingAs($admin);
    $this->get("/stock/counts/{$theirs->id}")->assertNotFound();
    $this->get("/stock/counts/{$theirs->id}/review")->assertNotFound();
    $this->putJson("/stock/counts/{$theirs->id}/lines/{$this->pen->id}", ['counted_quantity' => '1'])->assertNotFound();
    $this->post("/stock/counts/{$theirs->id}/post", ['version' => 1])->assertNotFound();
    $this->delete("/stock/counts/{$theirs->id}")->assertNotFound();
    $this->post('/stock/counts', ['company_id' => $foreign->id, 'scope' => 'all', 'client_uuid' => (string) Str::uuid()])->assertSessionHasErrors('company_id');
    $this->get('/stock/counts')->assertInertia(fn (AssertableInertia $p) => $p->has('counts', 0));

    // A draft count has no number and no place in the history (S-48); a posted one has both.
    $mine = startCount();
    countLine($mine, $this->pen, '3')->assertOk();
    $this->get('/stock/records?type=count')->assertInertia(fn (AssertableInertia $p) => $p->has('records.data', 0));
    $this->get("/stock/records/{$mine->id}/print")->assertNotFound();
    postCount($mine)->assertSessionHasNoErrors();
    $this->get('/stock/records?type=count')->assertInertia(fn (AssertableInertia $p) => $p->has('records.data', 1)->where('records.data.0.number', 'SO-C001-2026-0001'));
})->group('T-STK-05');

test('a posted count shows its system, counted and difference, with the adjustment value for purchases.manage only', function () {
    StockChecks::stock($this->company, $this->paper, '10', 58_000);
    $count = startCount();
    countLine($count, $this->paper, '9')->assertOk();
    postCount($count)->assertSessionHasNoErrors();

    $this->get("/stock/records/{$count->id}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('stock/records/show')
        ->where('record.number', 'SO-C001-2026-0001')->where('record.scope_label', 'Semua barang')->where('record.type_label', fn ($l) => str_contains((string) $l, 'Hitung'))
        ->where('lines.0.system_quantity', '10.000')->where('lines.0.counted_quantity', '9.000')->where('lines.0.difference', '-1.000')->where('lines.0.value', -58_000)
        ->where('availability.A-STK-02.visible', false));
    $print = $this->get("/stock/records/{$count->id}/print")->assertOk();
    $print->assertSee('SO-C001-2026-0001')->assertSee('Sistem')->assertSee('Dihitung')->assertSee('Selisih')->assertSee('−1')->assertSee('−Rp')->assertSee('Cakupan');

    $admin = User::factory()->admin([$this->company])->create(['can_purchases' => false]);
    $this->actingAs($admin);
    $this->get("/stock/records/{$count->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('lines.0.value', null)->where('lines.0.difference', '-1.000'));
    $this->get("/stock/records/{$count->id}/print")->assertOk()->assertDontSee('Nilai')->assertDontSee('−Rp');
})->group('T-STK-05');

test('the database keeps a count line whole: the counted total and its system quantity come together', function () {
    $count = startCount();
    $line = fn (array $values) => DB::transaction(fn () => DB::table('stock_record_lines')->insert([
        'stock_record_id' => $count->id, 'position' => 1, 'product_id' => $this->pen->id, ...$values,
    ]));
    expect(fn () => $line(['counted_quantity' => '3', 'system_quantity' => null]))->toThrow(QueryException::class);
    expect(fn () => $line(['counted_quantity' => null, 'system_quantity' => '3']))->toThrow(QueryException::class);
    $line(['counted_quantity' => '3', 'system_quantity' => '5']);
    expect(fn () => DB::transaction(fn () => DB::table('stock_record_lines')->where('stock_record_id', $count->id)->update(['system_quantity' => null])))
        ->toThrow(QueryException::class);
    $line2 = fn () => DB::table('stock_record_lines')->where('stock_record_id', $count->id)->update(['counted_quantity' => null, 'system_quantity' => null]);
    expect($line2())->toBe(1);
})->group('T-STK-05');

test('S-47 numbering: the SO number is drawn on posting, runs per company and year and is never reused', function () {
    StockChecks::stock($this->company, $this->pen, '10', 1_000);
    $first = startCount();
    $second = startCount();
    expect($first->number)->toBeNull()->and($second->number)->toBeNull();
    countLine($second, $this->pen, '9')->assertOk();
    countLine($first, $this->pen, '9')->assertOk();
    postCount($second)->assertSessionHasNoErrors();
    expect($second->fresh()->number)->toBe('SO-C001-2026-0001');
    // Deleting a draft draws nothing and uses nothing.
    $draft = startCount();
    $this->delete("/stock/counts/{$draft->id}")->assertSessionHasNoErrors();
    postCount($first)->assertSessionHasNoErrors();
    expect($first->fresh()->number)->toBe('SO-C001-2026-0002');

    $this->travelTo(CarbonImmutable::parse('2027-01-05 03:00:00', 'UTC'));
    $next = startCount();
    countLine($next, $this->pen, '9')->assertOk();
    postCount($next)->assertSessionHasNoErrors();
    expect($next->fresh()->number)->toBe('SO-C001-2027-0001');

    $other = Company::factory()->create(['code' => 'C002']);
    $this->post('/stock/counts', ['company_id' => $other->id, 'scope' => 'all', 'client_uuid' => (string) Str::uuid()])->assertSessionHasNoErrors();
    $theirs = StockRecord::query()->where('company_id', $other->id)->sole();
    StockChecks::stock($other, $this->pen, '4', 1_000);
    $this->putJson("/stock/counts/{$theirs->id}/lines/{$this->pen->id}", ['counted_quantity' => '3'])->assertOk();
    postCount($theirs)->assertSessionHasNoErrors();
    expect($theirs->fresh()->number)->toBe('SO-C002-2027-0001');
})->group('T-STK-05');
