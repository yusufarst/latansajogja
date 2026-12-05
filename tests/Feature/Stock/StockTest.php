<?php

use App\Domain\Stock\StockLedger;
use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\CompanyTaxSetting;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseLine;
use App\Models\StockRecord;
use App\Models\Supplier;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;

/*
 * T-STK-01 balances, the stock card and VR-03; T-STK-02 receiving and *Batalkan penerimaan*; T-LIST-01 (stock)
 * lists inside the company scope with a fixed query count (S8). Issues, deliveries and counts add their own checks.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->company = stockCompany('C001');
    $this->supplier = Supplier::factory()->create(['name' => 'CV Pemasok Contoh']);
    $this->paper = Product::factory()->create(['name' => 'Kertas A4 80 g', 'unit' => 'rim', 'kind' => 'goods', 'track_stock' => true]);
    $this->pen = Product::factory()->create(['name' => 'Pulpen Hitam', 'unit' => 'pcs', 'kind' => 'goods', 'track_stock' => true]);
    $this->owner = User::factory()->owner()->create();
    $this->actingAs($this->owner);
});

function stockCompany(string $code): Company
{
    return Company::factory()->create(['code' => $code, 'legal_name' => "CV Contoh {$code}", 'city' => 'Yogyakarta']);
}

/** An ordered purchase with a tracked line (10 rim @ 52.000) and a free-text line that is not into stock. */
function orderedPurchase(array $overrides = []): Purchase
{
    $purchase = new Purchase([
        'company_id' => test()->company->id, 'supplier_id' => test()->supplier->id, 'status' => 'ordered', 'tax_mode' => 'none',
        'order_date' => '2026-06-09', 'po_title' => 'Purchase Order', ...$overrides,
    ]);
    $purchase->forceFill(['client_uuid' => (string) Str::uuid()])->save();
    foreach ([
        ['product_id' => test()->paper->id, 'name' => 'Kertas A4 80 g', 'quantity' => '10', 'unit' => 'rim', 'unit_price' => 52_000, 'into_stock' => true],
        ['product_id' => null, 'name' => 'Ongkos bongkar', 'quantity' => '1', 'unit' => 'kali', 'unit_price' => 30_000, 'into_stock' => false],
    ] as $i => $data) {
        $line = new PurchaseLine(['position' => $i + 1, ...$data]);
        $line->purchase_id = $purchase->id;
        $line->save();
    }

    return $purchase->refresh();
}

/** @param  list<array<string, mixed>>  $lines */
function receive(array $lines, array $overrides = []): TestResponse
{
    return test()->post('/stock/receipts', [
        'company_id' => test()->company->id, 'source' => 'opening', 'record_date' => '2026-06-10',
        'client_uuid' => (string) Str::uuid(), 'lines' => $lines, ...$overrides,
    ]);
}

function balance(Product $product, ?Company $company = null): object
{
    return DB::table('stock_balances')->where('company_id', ($company ?? test()->company)->id)->where('product_id', $product->id)->first()
        ?? (object) ['quantity' => '0.000', 'value' => 0, 'last_cost' => null, 'cost_incomplete' => false];
}

/** BR-100: every balance equals the sum of its movements. */
function assertLedgerBalanced(): void
{
    $rows = DB::select('select b.company_id, b.product_id, b.quantity, b.value, coalesce(sum(m.quantity), 0) as mq, coalesce(sum(m.value), 0) as mv
        from stock_balances b left join stock_movements m on m.company_id = b.company_id and m.product_id = b.product_id
        group by b.company_id, b.product_id, b.quantity, b.value');
    foreach ($rows as $r) {
        expect((string) $r->quantity)->toBe(number_format((float) $r->mq, 3, '.', ''))
            ->and((int) $r->value)->toBe((int) $r->mv);
    }
}

// ─── T-STK-02 receiving ──────────────────────────────────────────────────────────────────────────────────────────────

test('receiving from a purchase: partial then complete, the purchase follows, a line not into stock only records the arrival', function () {
    $purchase = orderedPurchase();
    [$paperLine, $freeLine] = $purchase->lines()->get()->all();

    receive([['purchase_line_id' => $paperLine->id, 'quantity' => '4']], ['source' => 'purchase', 'purchase_id' => $purchase->id])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($purchase->refresh()->status)->toBe('partially_received')
        ->and(balance($this->paper)->quantity)->toBe('4.000')
        ->and(balance($this->paper)->value)->toBe(208_000)
        ->and(balance($this->paper)->last_cost)->toBe(52_000);
    $first = StockRecord::query()->sole();
    expect($first->number)->toBe('TB-C001-2026-0001')->and($first->status)->toBe('posted')
        ->and($first->supplier_id)->toBe($this->supplier->id)->and($first->sequence)->toBe(1);

    receive([
        ['purchase_line_id' => $paperLine->id, 'quantity' => '6'],
        ['purchase_line_id' => $freeLine->id, 'quantity' => '1'],
    ], ['source' => 'purchase', 'purchase_id' => $purchase->id])->assertSessionHasNoErrors();
    expect($purchase->refresh()->status)->toBe('received')
        ->and(balance($this->paper)->quantity)->toBe('10.000')
        ->and(DB::table('stock_movements')->count())->toBe(2)
        ->and(StockRecord::query()->latest('id')->first()->number)->toBe('TB-C001-2026-0002')
        ->and(ActivityLog::query()->where('action', 'A-STK-01')->count())->toBe(2);
    assertLedgerBalanced();

    // Nothing is left to receive: the purchase no longer accepts receipts.
    receive([['purchase_line_id' => $paperLine->id, 'quantity' => '1']], ['source' => 'purchase', 'purchase_id' => $purchase->id])
        ->assertSessionHasErrors('purchase_id');
})->group('T-STK-02');

test('a line above ordered − received is refused with the remainder, and nothing is stored', function () {
    $purchase = orderedPurchase();
    $line = $purchase->lines()->first();
    receive([['purchase_line_id' => $line->id, 'quantity' => '7']], ['source' => 'purchase', 'purchase_id' => $purchase->id]);

    receive([['purchase_line_id' => $line->id, 'quantity' => '3.5']], ['source' => 'purchase', 'purchase_id' => $purchase->id])
        ->assertSessionHasErrors(['lines.0.quantity' => 'Jumlah melebihi sisa pesanan (3 rim).']);
    expect(StockRecord::query()->count())->toBe(1)->and(balance($this->paper)->quantity)->toBe('7.000');

    // A second receipt for the last open quantity: the first one takes it, the next is refused under the purchase lock.
    receive([['purchase_line_id' => $line->id, 'quantity' => '3']], ['source' => 'purchase', 'purchase_id' => $purchase->id])->assertSessionHasNoErrors();
    receive([['purchase_line_id' => $line->id, 'quantity' => '3']], ['source' => 'purchase', 'purchase_id' => $purchase->id])->assertSessionHasErrors();
    expect(balance($this->paper)->quantity)->toBe('10.000');
})->group('T-STK-02');

test('the default cost of a PKP purchase with prices including PPN leaves PPN out', function () {
    CompanyTaxSetting::query()->create([
        'company_id' => $this->company->id, 'effective_from' => '2026-01-01', 'is_pkp' => true, 'ppn_rate' => '12.00',
        'dpp_numerator' => 11, 'dpp_denominator' => 12, 'rounding' => 'half_up', 'created_by' => $this->owner->id,
    ]);
    $purchase = orderedPurchase(['tax_mode' => 'inclusive']);
    $line = $purchase->lines()->first();
    receive([['purchase_line_id' => $line->id, 'quantity' => '1']], ['source' => 'purchase', 'purchase_id' => $purchase->id])
        ->assertSessionHasNoErrors();

    // 52.000 ÷ (1 + 12 % × 11/12) = 52.000 ÷ 1,11 = 46.846,8 → 46.847.
    expect(DB::table('stock_record_lines')->value('unit_cost'))->toBe(46_847)
        ->and(balance($this->paper)->value)->toBe(46_847);
})->group('T-STK-02');

test('standalone receipts: a line without cost takes the average, else the last cost, else 0 with HPP belum lengkap', function () {
    receive([['product_id' => $this->paper->id, 'quantity' => '2', 'unit_cost' => null]])->assertSessionHasNoErrors();
    expect(balance($this->paper)->value)->toBe(0)->and((bool) balance($this->paper)->cost_incomplete)->toBeTrue()
        ->and(DB::table('stock_record_lines')->value('cost_incomplete'))->toBeTrue();

    receive([['product_id' => $this->paper->id, 'quantity' => '3', 'unit_cost' => 50_000]], ['source' => 'no_po', 'supplier_id' => $this->supplier->id])
        ->assertSessionHasNoErrors();
    expect(balance($this->paper)->quantity)->toBe('5.000')->and(balance($this->paper)->value)->toBe(150_000)
        ->and((bool) balance($this->paper)->cost_incomplete)->toBeFalse()->and(balance($this->paper)->last_cost)->toBe(50_000);

    // Without a cost: the average 150.000 ÷ 5 = 30.000 per rim, and the last cost stays.
    receive([['product_id' => $this->paper->id, 'quantity' => '1', 'unit_cost' => null]])->assertSessionHasNoErrors();
    expect(balance($this->paper)->value)->toBe(180_000)->and(balance($this->paper)->last_cost)->toBe(50_000);
    assertLedgerBalanced();
})->group('T-STK-02');

test('receipts are refused for a future date, an untracked product and duplicate lines; a repeated client_uuid stores one record', function () {
    receive([['product_id' => $this->paper->id, 'quantity' => '1']], ['record_date' => '2026-06-11'])->assertSessionHasErrors('record_date');
    $untracked = Product::factory()->create(['kind' => 'goods', 'track_stock' => false]);
    receive([['product_id' => $untracked->id, 'quantity' => '1']])->assertSessionHasErrors('lines.0.product_id');
    receive([['product_id' => $this->paper->id, 'quantity' => '1'], ['product_id' => $this->paper->id, 'quantity' => '2']])
        ->assertSessionHasErrors('lines.1.product_id');
    receive([['product_id' => $this->paper->id, 'quantity' => '0']])->assertSessionHasErrors('lines.0.quantity');
    expect(StockRecord::query()->count())->toBe(0);

    $uuid = (string) Str::uuid();
    receive([['product_id' => $this->paper->id, 'quantity' => '1']], ['client_uuid' => $uuid])->assertSessionHasNoErrors();
    receive([['product_id' => $this->paper->id, 'quantity' => '1']], ['client_uuid' => $uuid])->assertSessionHasNoErrors();
    expect(StockRecord::query()->count())->toBe(1)->and(balance($this->paper)->quantity)->toBe('1.000');
    $this->postJson('/stock/receipts', [
        'company_id' => $this->company->id, 'source' => 'no_po', 'record_date' => '2026-06-10', 'client_uuid' => $uuid,
        'lines' => [['product_id' => $this->paper->id, 'quantity' => '1']],
    ])->assertStatus(409)->assertJsonPath('error.code', 'IDEMPOTENCY_MISMATCH');
})->group('T-STK-02', 'T-SCAN-02');

test('without purchases.manage the cost sent is ignored: the purchase price applies and no value is shown', function () {
    $admin = User::factory()->admin([$this->company])->create(['can_purchases' => false]);
    $this->actingAs($admin);
    $purchase = orderedPurchase();
    $line = $purchase->lines()->first();
    receive([['purchase_line_id' => $line->id, 'quantity' => '2', 'unit_cost' => 1]], ['source' => 'purchase', 'purchase_id' => $purchase->id])
        ->assertSessionHasNoErrors();
    expect(balance($this->paper)->value)->toBe(104_000);

    $this->get("/stock/receipts/create?purchase={$purchase->id}")->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('stock/receipts/create')
            ->where('canSeeCosts', false)->where('purchase.lines.0.unit_cost', null)->where('purchase.lines.0.remaining', '8.000'));
    $this->get('/stock')->assertInertia(fn (AssertableInertia $page) => $page->where('balances.data.0.value', null)->where('totalValue', null));
    $this->get("/stock/{$this->paper->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('movements.data.0.value', null)->where('balances.0.average_cost', null));
    $record = StockRecord::query()->sole();
    $this->get("/stock/records/{$record->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('lines.0.unit_cost', null));
    $this->get("/stock/records/{$record->id}/print")->assertOk()->assertDontSee('Biaya per satuan');
})->group('T-STK-01', 'T-STK-02');

test('Batalkan penerimaan needs a reason, removes the quantity at the current average and reopens the purchase', function () {
    $purchase = orderedPurchase();
    [$line, $freeLine] = $purchase->lines()->get()->all();
    receive([['product_id' => $this->paper->id, 'quantity' => '2', 'unit_cost' => 40_000]])->assertSessionHasNoErrors();
    receive([['purchase_line_id' => $line->id, 'quantity' => '10'], ['purchase_line_id' => $freeLine->id, 'quantity' => '1']],
        ['source' => 'purchase', 'purchase_id' => $purchase->id])->assertSessionHasNoErrors();
    expect($purchase->refresh()->status)->toBe('received')->and(balance($this->paper)->value)->toBe(600_000);
    $record = StockRecord::query()->where('purchase_id', $purchase->id)->sole();

    $this->post("/stock/records/{$record->id}/cancel", ['reason' => 'pendek'])->assertSessionHasErrors('reason');
    $this->post("/stock/records/{$record->id}/cancel", ['reason' => 'Salah input jumlah barang'])->assertRedirect("/stock/records/{$record->id}");

    // 12 rim worth 600.000; removing 10 takes mulDiv(600.000, 10, 12) = 500.000.
    expect($record->refresh()->status)->toBe('cancelled')->and($record->number)->toBe('TB-C001-2026-0002')
        ->and(balance($this->paper)->quantity)->toBe('2.000')->and(balance($this->paper)->value)->toBe(100_000)
        ->and(balance($this->paper)->last_cost)->toBe(40_000)
        ->and($purchase->refresh()->status)->toBe('ordered')
        ->and(DB::table('stock_movements')->where('kind', 'receipt_cancel')->value('value'))->toBe(-500_000)
        ->and(ActivityLog::query()->where('action', 'A-STK-02')->value('reason'))->toBe('Salah input jumlah barang');
    assertLedgerBalanced();

    $this->post("/stock/records/{$record->id}/cancel", ['reason' => 'Salah input jumlah barang'])->assertSessionHasErrors('reason');
})->group('T-STK-02');

test('Batalkan penerimaan is refused while negative stock is blocked and the balance would go below zero', function () {
    receive([['product_id' => $this->paper->id, 'quantity' => '5', 'unit_cost' => 10_000]])->assertSessionHasNoErrors();
    $record = StockRecord::query()->sole();
    // Another removal (a delivery, S9) takes 3 of the 5.
    DB::transaction(function () {
        StockLedger::lock($this->company->id, [$this->paper->id]);
        $line = DB::table('stock_record_lines')->value('id');
        StockLedger::decrease('issue', ['stock_record_line_id' => $line], $this->company->id, $this->paper->id, '3', '2026-06-10', $this->owner->id);
    });

    $this->get("/stock/records/{$record->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('availability.A-STK-02.enabled', false)
        ->where('availability.A-STK-02.reason', 'Stok Kertas A4 80 g tinggal 2 rim; pembatalan membuatnya minus. Koreksi lewat Hitung stok.'));
    $this->post("/stock/records/{$record->id}/cancel", ['reason' => 'Salah input jumlah barang'])->assertSessionHasErrors('reason');
    expect($record->refresh()->status)->toBe('posted')->and(balance($this->paper)->quantity)->toBe('2.000');

    // With Stok boleh minus the cancellation goes through and flags the balance.
    $this->company->forceFill(['stock_negative_allowed' => true])->save();
    $this->post("/stock/records/{$record->id}/cancel", ['reason' => 'Salah input jumlah barang'])->assertSessionHasNoErrors();
    expect(balance($this->paper)->quantity)->toBe('-3.000')->and((bool) balance($this->paper)->cost_incomplete)->toBeTrue();
    assertLedgerBalanced();
})->group('T-STK-02');

test('the ledger is append-only and a posted record keeps its content', function () {
    receive([['product_id' => $this->paper->id, 'quantity' => '1', 'unit_cost' => 1_000]])->assertSessionHasNoErrors();
    $record = StockRecord::query()->sole();

    foreach ([
        fn () => DB::table('stock_movements')->update(['value' => 0]),
        fn () => DB::table('stock_movements')->delete(),
        fn () => DB::table('stock_records')->where('id', $record->id)->update(['record_date' => '2026-06-01']),
        fn () => DB::table('stock_records')->where('id', $record->id)->delete(),
        fn () => DB::table('stock_records')->where('id', $record->id)->update(['status' => 'cancelled']),
    ] as $statement) {
        expect(fn () => DB::transaction($statement))->toThrow(QueryException::class);
    }
    // A line joins a posted record only in the transaction that posted it.
    $old = (new StockRecord)->forceFill([
        'company_id' => $this->company->id, 'type' => 'receipt', 'status' => 'posted', 'number' => 'TB-C001-2025-0001', 'period_key' => '2025',
        'sequence' => 1, 'record_date' => '2025-12-01', 'source' => 'opening', 'posted_at' => '2025-12-01 01:00:00+00', 'client_uuid' => (string) Str::uuid(),
    ]);
    $old->save();
    expect(fn () => DB::transaction(fn () => DB::table('stock_record_lines')->insert([
        'stock_record_id' => $old->id, 'product_id' => $this->paper->id, 'quantity' => '1',
    ])))->toThrow(QueryException::class);

    // A count posted earlier: its lines no longer change.
    $count = (new StockRecord)->forceFill([
        'company_id' => $this->company->id, 'type' => 'count', 'status' => 'draft', 'record_date' => '2025-12-01', 'scope' => 'all',
        'client_uuid' => (string) Str::uuid(),
    ]);
    $count->save();
    DB::table('stock_record_lines')->insert(['stock_record_id' => $count->id, 'product_id' => $this->paper->id, 'counted_quantity' => '1', 'system_quantity' => '1']);
    DB::table('stock_records')->where('id', $count->id)->update([
        'status' => 'posted', 'number' => 'SO-C001-2025-0001', 'period_key' => '2025', 'sequence' => 1, 'posted_at' => '2025-12-01 01:00:00+00',
    ]);
    expect(fn () => DB::transaction(fn () => DB::table('stock_record_lines')->where('stock_record_id', $count->id)->update(['counted_quantity' => '2'])))
        ->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => DB::table('stock_records')->where('id', $count->id)->update(['status' => 'cancelled', 'cancel_reason' => 'Contoh alasan batal', 'cancelled_at' => now()])))
        ->toThrow(QueryException::class);
})->group('T-STK-02');

// ─── T-STK-01 balances, the stock card and the scope ─────────────────────────────────────────────────────────────────

test('the stock card runs in time order with a running quantity, numbered across pages', function () {
    foreach (range(1, 27) as $i) {
        $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC')->addMinutes($i));
        receive([['product_id' => $this->pen->id, 'quantity' => '1', 'unit_cost' => 1_000 + $i]])->assertSessionHasNoErrors();
    }
    assertLedgerBalanced();

    $this->get("/stock/{$this->pen->id}")->assertInertia(fn (AssertableInertia $page) => $page->component('stock/show')
        ->where('movements.meta.current_page', 2)->where('movements.meta.from', 26)
        ->where('movements.data.0.no', 26)->where('movements.data.0.running', '26.000')
        ->where('movements.data.1.running', '27.000')->where('movements.data.1.value', 1_027)
        ->where('balances.0.quantity', '27.000')->where('balances.0.last_cost', 1_027));
    $this->get("/stock/{$this->pen->id}?page=1")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('movements.data.0.no', 1)->where('movements.data.0.running', '1.000')
        ->where('movements.data.0.record.number', 'TB-C001-2026-0001'));
})->group('T-STK-01', 'T-LIST-02');

test('stock pages stay inside the company scope; Nilai stok equals the sum of balance values', function () {
    $other = stockCompany('C002');
    receive([['product_id' => $this->paper->id, 'quantity' => '3', 'unit_cost' => 2_000]])->assertSessionHasNoErrors();
    receive([['product_id' => $this->pen->id, 'quantity' => '4', 'unit_cost' => 500]], ['company_id' => $other->id])->assertSessionHasNoErrors();
    $otherRecord = StockRecord::query()->where('company_id', $other->id)->sole();

    $admin = User::factory()->admin([$this->company])->create();
    $this->actingAs($admin);
    $this->get("/stock/records/{$otherRecord->id}")->assertNotFound();
    $this->get("/stock/records/{$otherRecord->id}/print")->assertNotFound();
    $this->post("/stock/records/{$otherRecord->id}/cancel", ['reason' => 'Salah input jumlah barang'])->assertNotFound();
    receive([['product_id' => $this->pen->id, 'quantity' => '1']], ['company_id' => $other->id])->assertSessionHasErrors('company_id');
    $this->get('/stock')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('balances.meta.total', 2)->where('totalValue', 6_000)
        ->where('balances.data.0.product.name', 'Kertas A4 80 g')->where('balances.data.0.value', 6_000)
        ->where('balances.data.1.quantity', '0.000'));
    $this->get('/stock/records')->assertInertia(fn (AssertableInertia $page) => $page->where('records.meta.total', 1));

    $this->actingAs($this->owner);
    $this->get('/stock')->assertInertia(fn (AssertableInertia $page) => $page->where('balances.meta.total', 4)->where('totalValue', 8_000));
    $this->get("/stock?company={$other->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('balances.meta.total', 2)->where('totalValue', 2_000));
})->group('T-STK-01', 'T-LIST-01');

// ─── T-LIST-01 stock lists ───────────────────────────────────────────────────────────────────────────────────────────

test('the stock and stock-record lists filter and search with a fixed number of queries', function () {
    $this->company->forceFill(['stock_negative_allowed' => true])->save();
    receive([['product_id' => $this->paper->id, 'quantity' => '2']])->assertSessionHasNoErrors();
    receive([['product_id' => $this->pen->id, 'quantity' => '5', 'unit_cost' => 700]], ['source' => 'no_po', 'supplier_reference' => 'SJ-SUP-77'])
        ->assertSessionHasNoErrors();
    DB::transaction(function () {
        StockLedger::lock($this->company->id, [$this->pen->id]);
        $line = DB::table('stock_record_lines')->where('product_id', $this->pen->id)->value('id');
        StockLedger::decrease('issue', ['stock_record_line_id' => $line], $this->company->id, $this->pen->id, '6', '2026-06-10', $this->owner->id);
    });

    $this->get('/stock?minus=1')->assertInertia(fn (AssertableInertia $page) => $page->where('balances.meta.total', 1)
        ->where('balances.data.0.product.name', 'Pulpen Hitam')->where('balances.data.0.quantity', '-1.000'));
    $this->get('/stock?hpp=1')->assertInertia(fn (AssertableInertia $page) => $page->where('balances.meta.total', 2));
    $this->get('/stock?q='.urlencode($this->paper->code))->assertInertia(fn (AssertableInertia $page) => $page->where('balances.meta.total', 1));
    $this->get('/stock/records?q=sup-77')->assertInertia(fn (AssertableInertia $page) => $page->where('records.meta.total', 1)
        ->where('records.data.0.source_label', 'Tanpa PO'));
    $this->get('/stock/records?type=issue')->assertInertia(fn (AssertableInertia $page) => $page->where('records.meta.total', 0));
    $this->get('/stock/records?from=2026-06-11')->assertInertia(fn (AssertableInertia $page) => $page->where('records.meta.total', 0));

    // The query count does not grow with the rows (no lazy loading, COMMON-STANDARD §3.8).
    $count = function (string $url): int {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->get($url)->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };
    $few = ['/stock' => $count('/stock'), '/stock/records' => $count('/stock/records')];
    foreach (Product::factory()->count(30)->create(['kind' => 'goods', 'track_stock' => true]) as $product) {
        receive([['product_id' => $product->id, 'quantity' => '1', 'unit_cost' => 100]])->assertSessionHasNoErrors();
    }
    foreach ($few as $url => $queries) {
        expect($count($url))->toBe($queries, $url);
    }
})->group('T-LIST-01');
