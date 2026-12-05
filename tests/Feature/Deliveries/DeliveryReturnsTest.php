<?php

use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\Delivery;
use App\Models\DeliveryReturn;
use App\Models\Document;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\DeliveryActions;
use Tests\Support\DeliveryScenario;

/*
 * T-DLV-04: returns of received goods (BR-54) — numbering, value at what was issued, the reopened remainder, the
 * refusals, idempotency and cancelling a return (S9).
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make();
    $this->actingAs($this->s->owner);
});

/** A received delivery of 2 laptops from stock (5 in stock at Rp 5.000.000) and 1 printer direct. */
function rtReceived(): Delivery
{
    DeliveryActions::stock();
    $delivery = DeliveryActions::sent();
    DeliveryActions::receive($delivery)->assertSessionHasNoErrors();

    return $delivery->refresh();
}

function rtPost(Delivery $delivery, array $lines, array $overrides = []): TestResponse
{
    return test()->post("/deliveries/{$delivery->id}/returns", [
        'return_date' => '2026-06-10', 'reason' => 'damaged', 'client_uuid' => (string) Str::uuid(), 'lines' => $lines, ...$overrides,
    ]);
}

function rtLaptopBalance(): object
{
    return DB::table('stock_balances')->where('product_id', test()->s->laptop->id)->first();
}

test('a return of 1 of 2 units numbers RT-C001-2026-0001, puts the unit back at its issue value and reopens it for delivery', function () {
    $delivery = rtReceived();
    $lines = $delivery->lines()->orderBy('position')->get();
    $sj = Document::query()->where('type', 'SJ')->sole();
    $hash = $sj->pdf_sha256;

    rtPost($delivery, [['delivery_line_id' => $lines[0]->id, 'quantity' => '1'], ['delivery_line_id' => $lines[1]->id, 'quantity' => '0']], ['note' => null])
        ->assertSessionHasNoErrors()->assertRedirect("/projects/{$this->s->project->id}/deliveries");

    $return = DeliveryReturn::query()->sole();
    expect($return->number)->toBe('RT-C001-2026-0001')->and($return->sequence)->toBe(1)->and($return->period_key)->toBe('2026')
        ->and($return->status)->toBe('posted')->and($return->reason)->toBe('damaged')
        ->and($return->lines)->toHaveCount(1)
        ->and(ActivityLog::query()->where('action', 'A-DLV-08')->count())->toBe(1);
    $move = DB::table('stock_movements')->where('kind', 'return')->sole();
    expect((int) $move->value)->toBe(5_000_000)->and($move->quantity)->toBe('1.000')
        ->and($move->delivery_return_line_id)->toBe($return->lines[0]->id)->and($move->delivery_line_id)->toBeNull()
        ->and($move->business_date)->toBe('2026-06-10')
        ->and(rtLaptopBalance()->quantity)->toBe('4.000')->and(rtLaptopBalance()->value)->toBe(20_000_000);

    // The remainder is reopened, the delivery stays Diterima and its documents never change.
    $this->get("/projects/{$this->s->project->id}/deliveries")->assertInertia(fn ($page) => $page
        ->where('deliveries.progress.0.delivered', '1.000')->where('deliveries.progress.0.remaining', '1.000')
        ->where('deliveries.deliveries.0.status', 'received')->where('deliveries.deliveries.0.lines.0.returned', '1.000')
        ->where('deliveries.deliveries.0.returns.0.number', 'RT-C001-2026-0001'));
    expect($delivery->refresh()->status)->toBe('received')
        ->and($sj->refresh()->status)->toBe('final')->and($sj->pdf_sha256)->toBe($hash);
    DeliveryActions::sent(lines: [['project_item_id' => $this->s->laptopItem->id, 'quantity' => '1', 'source' => 'stock']], overrides: ['client_uuid' => (string) Str::uuid()]);

    // The next return of the company gets the next number.
    rtPost($delivery, [['delivery_line_id' => $lines[0]->id, 'quantity' => '1']])->assertSessionHasNoErrors();
    expect(DeliveryReturn::query()->latest('id')->first()->number)->toBe('RT-C001-2026-0002');
})->group('T-DLV-04');

test('the value of a part-returned line is its share of the value issued and the last unit takes the rest', function () {
    $this->s->laptopItem->forceFill(['quantity' => '3'])->save();
    DeliveryActions::stock('1', 4_000);
    DeliveryActions::stock('2', 3_000);
    $delivery = DeliveryActions::sent(lines: [['project_item_id' => $this->s->laptopItem->id, 'quantity' => '3', 'source' => 'stock']]);
    DeliveryActions::receive($delivery)->assertSessionHasNoErrors();
    $line = $delivery->lines()->sole();
    expect(DB::table('stock_movements')->where('kind', 'delivery')->sole()->value)->toBe(-10_000);

    foreach ([1, 1, 1] as $unit) {
        rtPost($delivery, [['delivery_line_id' => $line->id, 'quantity' => '1']])->assertSessionHasNoErrors();
    }
    expect(DB::table('stock_movements')->where('kind', 'return')->orderBy('id')->pluck('value')->map(fn ($v) => (int) $v)->all())->toBe([3_333, 3_333, 3_334])
        ->and(rtLaptopBalance()->quantity)->toBe('3.000')->and(rtLaptopBalance()->value)->toBe(10_000);
    rtPost($delivery, [['delivery_line_id' => $line->id, 'quantity' => '1']])->assertSessionHasErrors(['lines.0.quantity' => 'Melebihi jumlah yang bisa diretur (sisa 0 pcs).']);
})->group('T-DLV-04');

test('a Langsung dari pemasok line is returned without moving stock', function () {
    $delivery = rtReceived();
    $direct = $delivery->lines()->where('source', 'direct')->sole();
    rtPost($delivery, [['delivery_line_id' => $direct->id, 'quantity' => '1']], ['reason' => 'wrong_item'])->assertSessionHasNoErrors();
    expect(DB::table('stock_movements')->where('kind', 'return')->count())->toBe(0)->and(DeliveryReturn::query()->sole()->reason)->toBe('wrong_item');
})->group('T-DLV-04');

test('a return above what is left, in the future, before the receipt, without lines or Lainnya without a note is refused', function () {
    $delivery = rtReceived();
    $line = $delivery->lines()->where('source', 'stock')->sole();
    rtPost($delivery, [['delivery_line_id' => $line->id, 'quantity' => '2.001']])->assertSessionHasErrors(['lines.0.quantity' => 'Melebihi jumlah yang bisa diretur (sisa 2 pcs).']);
    rtPost($delivery, [['delivery_line_id' => $line->id, 'quantity' => '1']], ['return_date' => '2026-06-11'])->assertSessionHasErrors('return_date');
    rtPost($delivery, [['delivery_line_id' => $line->id, 'quantity' => '1']], ['return_date' => '2026-06-09'])->assertSessionHasErrors('return_date');
    rtPost($delivery, [['delivery_line_id' => $line->id, 'quantity' => '0']])->assertSessionHasErrors('lines');
    rtPost($delivery, [['delivery_line_id' => $line->id, 'quantity' => '1']], ['reason' => 'other'])->assertSessionHasErrors('note');
    rtPost($delivery, [['delivery_line_id' => $line->id, 'quantity' => '1']], ['reason' => 'tidak-ada'])->assertSessionHasErrors('reason');
    rtPost($delivery, [['delivery_line_id' => 999_999, 'quantity' => '1']])->assertSessionHasErrors('lines.0.delivery_line_id');
    rtPost($delivery, [['delivery_line_id' => $line->id, 'quantity' => '1']], ['reason' => 'other', 'note' => 'Warna tidak sesuai pesanan'])->assertSessionHasNoErrors();
    expect(DeliveryReturn::query()->count())->toBe(1)->and(DeliveryReturn::query()->sole()->note)->toBe('Warna tidak sesuai pesanan');
})->group('T-DLV-04');

test('only a received goods delivery has returns', function () {
    DeliveryActions::stock();
    $sent = DeliveryActions::sent();
    $line = $sent->lines()->where('source', 'stock')->sole();
    rtPost($sent, [['delivery_line_id' => $line->id, 'quantity' => '1']])->assertSessionHasErrors(['delivery' => 'Retur hanya untuk pengiriman barang yang sudah diterima.']);
    $this->post("/projects/{$this->s->project->id}/handovers", [
        'date' => '2026-06-10', 'recipient_name' => 'Bpk. Penerima', 'client_uuid' => (string) Str::uuid(),
        'lines' => [['project_item_id' => $this->s->serviceItem->id, 'quantity' => '1']],
    ])->assertSessionHasNoErrors();
    $handover = Delivery::query()->where('kind', 'service')->sole();
    rtPost($handover, [['delivery_line_id' => $handover->lines()->sole()->id, 'quantity' => '1']])->assertSessionHasErrors('delivery');
    expect(DeliveryReturn::query()->count())->toBe(0);
    // The database guard says the same.
    expect(fn () => DB::transaction(fn () => DB::table('delivery_returns')->insert([
        'company_id' => $this->s->company->id, 'project_id' => $this->s->project->id, 'delivery_id' => $sent->id, 'number' => 'RT-X-2026-0001',
        'period_key' => '2026', 'sequence' => 1, 'return_date' => '2026-06-10', 'reason' => 'damaged', 'status' => 'posted',
        'client_uuid' => (string) Str::uuid(), 'created_at' => now(),
    ])))->toThrow(QueryException::class);
})->group('T-DLV-04');

test('a repeated client_uuid returns the first return; the same key with other lines is a 409', function () {
    $delivery = rtReceived();
    $line = $delivery->lines()->where('source', 'stock')->sole();
    $uuid = (string) Str::uuid();
    rtPost($delivery, [['delivery_line_id' => $line->id, 'quantity' => '1']], ['client_uuid' => $uuid])->assertSessionHasNoErrors();
    rtPost($delivery, [['delivery_line_id' => $line->id, 'quantity' => '1']], ['client_uuid' => $uuid])->assertSessionHasNoErrors();
    expect(DeliveryReturn::query()->count())->toBe(1)->and(DB::table('stock_movements')->where('kind', 'return')->count())->toBe(1);
    $this->postJson("/deliveries/{$delivery->id}/returns", ['return_date' => '2026-06-10', 'reason' => 'damaged', 'client_uuid' => $uuid,
        'lines' => [['delivery_line_id' => $line->id, 'quantity' => '2']]])->assertStatus(409)->assertJsonPath('error.code', 'IDEMPOTENCY_MISMATCH');
})->group('T-DLV-04');

test('cancelling a return reverses its stock exactly and restores the delivered quantity; a second cancel changes nothing', function () {
    $delivery = rtReceived();
    $line = $delivery->lines()->where('source', 'stock')->sole();
    rtPost($delivery, [['delivery_line_id' => $line->id, 'quantity' => '1']])->assertSessionHasNoErrors();
    $return = DeliveryReturn::query()->sole();

    $this->post("/returns/{$return->id}/cancel", ['reason' => 'Retur'])->assertSessionHasErrors('reason');
    $this->post("/returns/{$return->id}/cancel", ['reason' => 'Retur salah dicatat'])->assertSessionHasNoErrors();
    $return->refresh();
    $move = DB::table('stock_movements')->where('kind', 'return')->sole();
    $back = DB::table('stock_movements')->where('kind', 'return_cancel')->sole();
    expect($return->status)->toBe('cancelled')->and($return->cancel_reason)->toBe('Retur salah dicatat')
        ->and((int) $back->value)->toBe(-(int) $move->value)->and($back->reverses_movement_id)->toBe($move->id)
        ->and($back->delivery_return_line_id)->toBe($move->delivery_return_line_id)
        ->and(rtLaptopBalance()->quantity)->toBe('3.000')->and(rtLaptopBalance()->value)->toBe(15_000_000)
        ->and(DeliveryReturn::query()->count())->toBe(1)
        ->and(ActivityLog::query()->where('action', 'A-DLV-09')->value('reason'))->toBe('Retur salah dicatat');
    $this->post("/returns/{$return->id}/cancel", ['reason' => 'Retur salah dicatat'])->assertSessionHasNoErrors();
    expect(DB::table('stock_movements')->where('kind', 'return_cancel')->count())->toBe(1);
    $this->get("/projects/{$this->s->project->id}/deliveries")->assertInertia(fn ($page) => $page->where('deliveries.progress.0.delivered', '2.000'));
    // A return is never deleted or edited in the database.
    expect(fn () => DB::transaction(fn () => DB::table('delivery_returns')->where('id', $return->id)->delete()))->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => DB::table('delivery_return_lines')->where('delivery_return_id', $return->id)->update(['quantity' => '2'])))->toThrow(QueryException::class);
})->group('T-DLV-04');

test('cancelling a return is refused once the replacement is delivered (BR-51)', function () {
    $delivery = rtReceived();
    $line = $delivery->lines()->where('source', 'stock')->sole();
    rtPost($delivery, [['delivery_line_id' => $line->id, 'quantity' => '1']])->assertSessionHasNoErrors();
    $return = DeliveryReturn::query()->sole();
    DeliveryActions::sent(lines: [['project_item_id' => $this->s->laptopItem->id, 'quantity' => '1', 'source' => 'stock']], overrides: ['client_uuid' => (string) Str::uuid()]);

    $this->get("/projects/{$this->s->project->id}/deliveries")->assertInertia(fn ($page) => $page
        ->where('deliveries.deliveries.1.returns.0.availability.A-DLV-09.enabled', false)
        ->where('deliveries.deliveries.1.returns.0.availability.A-DLV-09.reason', 'Barang pengganti sudah dikirim atau stoknya sudah terpakai. Batalkan pengiriman pengganti atau koreksi lewat Hitung stok.'));
    $this->post("/returns/{$return->id}/cancel", ['reason' => 'Retur salah dicatat'])
        ->assertSessionHasErrors(['reason' => 'Barang pengganti sudah dikirim atau stoknya sudah terpakai. Batalkan pengiriman pengganti atau koreksi lewat Hitung stok.']);
    expect($return->refresh()->status)->toBe('posted');
})->group('T-DLV-04');

test('cancelling a return is refused when its stock is gone while negative stock is blocked, and allowed when it is not', function () {
    $delivery = rtReceived();
    $line = $delivery->lines()->where('source', 'stock')->sole();
    rtPost($delivery, [['delivery_line_id' => $line->id, 'quantity' => '2']])->assertSessionHasNoErrors();
    $return = DeliveryReturn::query()->sole();
    expect(rtLaptopBalance()->quantity)->toBe('5.000');

    // Another project of the company takes all five.
    $client = $this->s->project->client;
    $other = Project::factory()->for($this->s->company)->for($client)->active()->create();
    $item = DeliveryScenario::item($other, 1, 'Laptop 14 inci', '5', 'goods', $this->s->laptop->id);
    $this->post("/projects/{$other->id}/deliveries", $this->s->payload([['project_item_id' => $item->id, 'quantity' => '5', 'source' => 'stock']],
        ['finalize' => true, 'finalize_uuid' => (string) Str::uuid()]))->assertSessionHasNoErrors();
    expect(rtLaptopBalance()->quantity)->toBe('0.000');

    $this->post("/returns/{$return->id}/cancel", ['reason' => 'Retur salah dicatat'])->assertSessionHasErrors('reason');
    expect($return->refresh()->status)->toBe('posted');

    Company::query()->whereKey($this->s->company->id)->update(['stock_negative_allowed' => true]);
    $this->post("/returns/{$return->id}/cancel", ['reason' => 'Retur salah dicatat'])->assertSessionHasNoErrors();
    expect($return->refresh()->status)->toBe('cancelled')->and(rtLaptopBalance()->quantity)->toBe('-2.000');
})->group('T-DLV-04');

test('returns of another company are a 404', function () {
    $delivery = rtReceived();
    $line = $delivery->lines()->where('source', 'stock')->sole();
    rtPost($delivery, [['delivery_line_id' => $line->id, 'quantity' => '1']])->assertSessionHasNoErrors();
    $return = DeliveryReturn::query()->sole();

    $this->actingAs(User::factory()->admin()->create());
    rtPost($delivery, [['delivery_line_id' => $line->id, 'quantity' => '1']])->assertNotFound();
    $this->post("/returns/{$return->id}/cancel", ['reason' => 'Retur salah dicatat'])->assertNotFound();
})->group('T-DLV-04');
