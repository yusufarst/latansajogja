<?php

use App\Models\Company;
use App\Models\Delivery;
use App\Models\Document;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\DeliveryActions;
use Tests\Support\DeliveryScenario;

/*
 * T-STK-03: delivering from stock (S9) — moving-average value (BR-102), refusal while negative stock is blocked
 * (BR-103) with nothing written, the stock lines as the only movers, and cancelling back at exactly the value issued.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make();
    $this->actingAs($this->s->owner);
});

function stkBalance(int $productId): object
{
    return DB::table('stock_balances')->where('product_id', $productId)->first()
        ?? (object) ['quantity' => '0.000', 'value' => 0, 'last_cost' => null, 'cost_incomplete' => false];
}

/** BR-100: every balance equals the sum of its movements. */
function stkAssertBalanced(): void
{
    foreach (DB::select('select b.quantity, b.value, coalesce(sum(m.quantity), 0) as mq, coalesce(sum(m.value), 0) as mv
        from stock_balances b left join stock_movements m on m.company_id = b.company_id and m.product_id = b.product_id
        group by b.company_id, b.product_id, b.quantity, b.value') as $r) {
        expect((string) $r->quantity)->toBe(number_format((float) $r->mq, 3, '.', ''))->and((int) $r->value)->toBe((int) $r->mv);
    }
}

function stkLaptopLine(string $quantity, string $source = 'stock'): array
{
    return [['project_item_id' => test()->s->laptopItem->id, 'quantity' => $quantity, 'source' => $source]];
}

test('Dari stok lines are issued at the moving average with the delivery line as source: 15 worth 33.000, deliver 4 → 8.800', function () {
    $this->s->laptopItem->forceFill(['quantity' => '10'])->save();
    DeliveryActions::stock('15', 2_200);
    expect(stkBalance($this->s->laptop->id)->value)->toBe(33_000);

    $delivery = DeliveryActions::sent(lines: stkLaptopLine('4'));
    $movement = DB::table('stock_movements')->where('kind', 'delivery')->sole();
    $balance = stkBalance($this->s->laptop->id);
    expect($delivery->status)->toBe('sent')
        ->and((int) $movement->value)->toBe(-8_800)->and($movement->quantity)->toBe('-4.000')
        ->and($movement->delivery_line_id)->toBe($delivery->lines()->sole()->id)
        ->and($movement->stock_record_line_id)->toBeNull()->and($movement->project_id)->toBe($this->s->project->id)
        ->and($movement->business_date)->toBe('2026-06-10')->and($movement->created_by)->toBe($this->s->owner->id)
        ->and($balance->quantity)->toBe('11.000')->and($balance->value)->toBe(24_200);
    stkAssertBalanced();
})->group('T-STK-03');

test('three pieces worth 10.000 issue 1 → 3.333 then 2 → 6.667, and the last piece takes the whole value', function () {
    $this->s->laptopItem->forceFill(['quantity' => '3'])->save();
    DeliveryActions::stock('1', 4_000);
    DeliveryActions::stock('2', 3_000);
    expect(stkBalance($this->s->laptop->id)->value)->toBe(10_000);

    DeliveryActions::sent(lines: stkLaptopLine('1'));
    DeliveryActions::sent(lines: stkLaptopLine('2'));
    expect(DB::table('stock_movements')->where('kind', 'delivery')->orderBy('id')->pluck('value')->map(fn ($v) => (int) $v)->all())
        ->toBe([-3_333, -6_667])
        ->and(stkBalance($this->s->laptop->id)->quantity)->toBe('0.000')->and(stkBalance($this->s->laptop->id)->value)->toBe(0);
    stkAssertBalanced();
})->group('T-STK-03');

test('Langsung dari pemasok lines and untracked products move no stock', function () {
    DeliveryActions::stock();
    DeliveryActions::sent(lines: [
        ['project_item_id' => $this->s->laptopItem->id, 'quantity' => '2', 'source' => 'direct'],
        ['project_item_id' => $this->s->printerItem->id, 'quantity' => '1', 'source' => 'direct'],
    ]);
    expect(DB::table('stock_movements')->where('kind', 'delivery')->count())->toBe(0)
        ->and(stkBalance($this->s->laptop->id)->quantity)->toBe('5.000')
        ->and(Delivery::query()->sole()->status)->toBe('sent');
})->group('T-STK-03');

test('a shortage refuses Simpan & finalkan with INSUFFICIENT_STOCK: nothing is written, no number is used, the draft stays', function () {
    DeliveryActions::stock('1');
    $before = stkBalance($this->s->laptop->id);
    // Sequences are not transactional: what other tests drew stays, so the check compares before and after.
    $sequence = (array) DB::selectOne('select last_value, is_called from document_number_seq');

    $response = $this->post("/projects/{$this->s->project->id}/deliveries", $this->s->payload(lines: stkLaptopLine('2'), overrides: ['finalize' => true, 'finalize_uuid' => (string) Str::uuid()]));
    $delivery = Delivery::query()->sole();
    $response->assertRedirect("/deliveries/{$delivery->id}/edit")->assertSessionHas('inertia.flash_data.shortages.0.name', 'Laptop 14 inci');
    expect($delivery->status)->toBe('draft')
        ->and(DB::table('stock_movements')->where('kind', 'delivery')->count())->toBe(0)
        ->and((array) stkBalance($this->s->laptop->id))->toBe((array) $before)
        ->and(Document::query()->where('type', 'SJ')->sole()->number)->toBeNull()
        ->and(DB::table('document_issues')->count())->toBe(0)
        ->and((array) DB::selectOne('select last_value, is_called from document_number_seq'))->toBe($sequence);

    // The same refusal from the document editor: 422 with the shortage of each product.
    $sj = Document::query()->where('type', 'SJ')->sole();
    $this->postJson("/documents/{$sj->id}/finalize", ['version' => $sj->version, 'client_uuid' => (string) Str::uuid()])
        ->assertStatus(422)->assertJsonPath('error.code', 'INSUFFICIENT_STOCK')
        ->assertJsonPath('error.shortages.0.available', '1.000')->assertJsonPath('error.shortages.0.needed', '2.000')
        ->assertJsonPath('error.message', 'Stok tidak cukup: Laptop 14 inci tersedia 1 pcs, perlu 2 pcs.');
    expect((array) DB::selectOne('select last_value, is_called from document_number_seq'))->toBe($sequence);

    // Receiving the missing piece lets the same draft go.
    DeliveryActions::stock('1');
    $this->postJson("/documents/{$sj->id}/finalize", ['version' => $sj->version, 'client_uuid' => (string) Str::uuid()])->assertOk();
    expect($delivery->refresh()->status)->toBe('sent')->and(stkBalance($this->s->laptop->id)->quantity)->toBe('0.000');
})->group('T-STK-03');

test('two items of one product are checked together against the balance', function () {
    DeliveryActions::stock('3');
    $second = DeliveryScenario::item($this->s->project, 4, 'Laptop 14 inci (tambahan)', '2', 'goods', $this->s->laptop->id);
    $this->post("/projects/{$this->s->project->id}/deliveries", $this->s->payload(lines: [
        ['project_item_id' => $this->s->laptopItem->id, 'quantity' => '2', 'source' => 'stock'],
        ['project_item_id' => $second->id, 'quantity' => '2', 'source' => 'stock'],
    ], overrides: ['finalize' => true, 'finalize_uuid' => (string) Str::uuid()]))->assertSessionHas('inertia.flash_data.shortages.0.needed', '4.000');
    expect(stkBalance($this->s->laptop->id)->quantity)->toBe('3.000');
})->group('T-STK-03');

test('while the company allows negative stock the delivery goes through and the cost is flagged HPP belum lengkap', function () {
    Company::query()->whereKey($this->s->company->id)->update(['stock_negative_allowed' => true]);
    // No stock history at all: the value is 0 and the movement is flagged.
    DeliveryActions::sent(lines: stkLaptopLine('2'));
    $balance = stkBalance($this->s->laptop->id);
    $movement = DB::table('stock_movements')->where('kind', 'delivery')->sole();
    expect($balance->quantity)->toBe('-2.000')->and($balance->value)->toBe(0)->and((bool) $balance->cost_incomplete)->toBeTrue()
        ->and((bool) $movement->cost_incomplete)->toBeTrue();
    stkAssertBalanced();
})->group('T-STK-03');

test('cancelling puts back exactly the value issued even after the average moved', function () {
    DeliveryActions::stock('5', 5_000_000);
    $delivery = DeliveryActions::sent(lines: stkLaptopLine('2'));
    DeliveryActions::stock('3', 6_000_000);
    expect(stkBalance($this->s->laptop->id)->quantity)->toBe('6.000')->and(stkBalance($this->s->laptop->id)->value)->toBe(33_000_000);

    $this->post("/deliveries/{$delivery->id}/cancel", ['reason' => 'Pengiriman dibatalkan klien'])->assertSessionHasNoErrors();
    $balance = stkBalance($this->s->laptop->id);
    expect($balance->quantity)->toBe('8.000')->and($balance->value)->toBe(43_000_000)
        ->and(DB::table('stock_movements')->where('kind', 'delivery_cancel')->sole()->value)->toBe(10_000_000);
    stkAssertBalanced();
})->group('T-STK-03');

test('only the stock lines count: a movement needs a real delivery line and a movement is never edited', function () {
    DeliveryActions::stock();
    DeliveryActions::sent(lines: stkLaptopLine('1'));
    $company = $this->s->company->id;
    $product = $this->s->laptop->id;
    expect(fn () => DB::transaction(fn () => DB::table('stock_movements')->insert([
        'company_id' => $company, 'product_id' => $product, 'occurred_at' => now(), 'business_date' => '2026-06-10', 'kind' => 'delivery',
        'quantity' => '-1.000', 'value' => -1, 'delivery_line_id' => 999_999,
    ])))->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => DB::table('stock_movements')->where('kind', 'delivery')->update(['value' => 0])))->toThrow(QueryException::class);
})->group('T-STK-03');

test('Simpan draf keeps the stock untouched and an untracked product cannot be a Dari stok line', function () {
    DeliveryActions::stock();
    DeliveryActions::draft(lines: stkLaptopLine('2'));
    expect(DB::table('stock_movements')->where('kind', 'delivery')->count())->toBe(0)->and(stkBalance($this->s->laptop->id)->quantity)->toBe('5.000');

    // The database refuses a stock line of an untracked product even when the action did not check.
    $other = DeliveryScenario::make('C002');
    expect(fn () => DB::transaction(function () use ($other) {
        $d = DB::table('deliveries')->insertGetId([
            'company_id' => $other->company->id, 'project_id' => $other->project->id, 'kind' => 'goods', 'status' => 'draft',
            'send_date' => '2026-06-10', 'client_uuid' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('delivery_lines')->insert(['delivery_id' => $d, 'project_item_id' => $other->printerItem->id, 'quantity' => '1', 'source' => 'stock']);
    }))->toThrow(QueryException::class);
    expect(Project::query()->count())->toBe(2);
})->group('T-STK-03');
