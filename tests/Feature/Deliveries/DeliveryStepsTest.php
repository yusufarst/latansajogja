<?php

use App\Domain\Projects\NextStep;
use App\Domain\Projects\ProjectProgress;
use App\Domain\Projects\ProjectStateBuilder;
use App\Models\Delivery;
use App\Models\Document;
use App\Models\Purchase;
use App\Models\Supplier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\DeliveryActions;
use Tests\Support\DeliveryScenario;

/*
 * T-DLV-01 (progress): the next-step rules 6–8 and the item progress read the real deliveries (S9), and a delivered or
 * referenced item cannot be deleted from the project (BR-15).
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make();
    $this->actingAs($this->s->owner);
});

function stepNow(): array
{
    $project = test()->s->project->fresh();
    $step = NextStep::evaluate(ProjectStateBuilder::one($project));

    return [$step->rule, $step->text];
}

test('rule 7 names what is left to deliver, rule 6 a draft Surat Jalan, rule 8 the receipt and then billing', function () {
    DeliveryActions::stock();
    [$rule, $text] = stepNow();
    expect($rule)->toBe(7)->and($text)->toBe('Kirim sisa 2 pcs Laptop 14 inci');

    DeliveryActions::draft();
    [$rule, $text] = stepNow();
    expect($rule)->toBe(6)->and($text)->toBe('Finalkan Surat Jalan');
    $sj = Document::query()->where('type', 'SJ')->sole();
    $this->get("/projects/{$this->s->project->id}/deliveries")->assertInertia(fn ($page) => $page
        ->where('nextStep.rule', 6)->where('nextStep.button.label', 'Buka Surat Jalan')->where('nextStep.button.href', "/documents/{$sj->id}"));

    $this->delete('/deliveries/'.Delivery::query()->sole()->id);
    $sent = DeliveryActions::sent();
    [$rule, $text] = stepNow();
    expect($rule)->toBe(8)->and($text)->toBe('Konfirmasi penerimaan barang');
    $this->get("/projects/{$this->s->project->id}/deliveries")->assertInertia(fn ($page) => $page
        ->where('nextStep.button.label', 'Konfirmasi diterima')->where('nextStep.button.href', "/projects/{$this->s->project->id}/deliveries"));

    DeliveryActions::receive($sent)->assertSessionHasNoErrors();
    // The service item is not a Surat Jalan item: rules 6–8 look at goods; billing (S11) is next.
    [$rule] = stepNow();
    expect($rule)->toBe(9);
})->group('T-DLV-01');

test('a draft that cannot be issued from stock reads Stok kurang with a way to receive goods', function () {
    DeliveryActions::stock('1');
    DeliveryActions::draft();
    [$rule, $text] = stepNow();
    expect($rule)->toBe(6)->and($text)->toBe('Stok kurang: Laptop 14 inci');
    $this->get("/projects/{$this->s->project->id}/deliveries")->assertInertia(fn ($page) => $page
        ->where('nextStep.button.label', 'Terima barang')->where('nextStep.button.href', '/stock/receipts/create'));

    // A purchase of the project that waits sends the user to receive it.
    $purchase = new Purchase(['company_id' => $this->s->company->id, 'supplier_id' => Supplier::factory()->create()->id, 'project_id' => $this->s->project->id,
        'status' => 'ordered', 'tax_mode' => 'none', 'order_date' => '2026-06-09', 'po_title' => 'Purchase Order']);
    $purchase->forceFill(['client_uuid' => (string) Str::uuid()])->save();
    $this->get("/projects/{$this->s->project->id}/deliveries")->assertInertia(fn ($page) => $page
        ->where('nextStep.button.href', "/stock/receipts/create?purchase={$purchase->id}"));
})->group('T-DLV-01');

test('delivered quantities follow the deliveries and the returns, and an item a delivery line points at cannot be deleted', function () {
    DeliveryActions::stock();
    $delivery = DeliveryActions::sent();
    DeliveryActions::receive($delivery)->assertSessionHasNoErrors();
    $itemIds = [$this->s->laptopItem->id, $this->s->printerItem->id];
    expect(ProjectProgress::delivered($itemIds))->toBe([$itemIds[0] => '2.000', $itemIds[1] => '1.000']);

    $line = $delivery->lines()->where('source', 'stock')->sole();
    $this->post("/deliveries/{$delivery->id}/returns", ['return_date' => '2026-06-10', 'reason' => 'damaged', 'client_uuid' => (string) Str::uuid(),
        'lines' => [['delivery_line_id' => $line->id, 'quantity' => '1.5']]])->assertSessionHasNoErrors();
    expect(ProjectProgress::delivered($itemIds)[$itemIds[0]])->toBe('0.500');

    $this->get("/projects/{$this->s->project->id}/items")->assertInertia(fn ($page) => $page
        ->where('items.0.delivered', '0.500')->where('items.0.locked', true)->where('items.2.locked', false));

    // Cancelling the delivery frees the quantities but the row stays referenced by its (cancelled) lines.
    $this->s->project->refresh();
    $handover = $this->post("/projects/{$this->s->project->id}/handovers", [
        'date' => '2026-06-10', 'recipient_name' => 'Bpk. Penerima', 'client_uuid' => (string) Str::uuid(),
        'lines' => [['project_item_id' => $this->s->serviceItem->id, 'quantity' => '1']],
    ]);
    $handover->assertSessionHasNoErrors();
    $handoverId = Delivery::query()->where('kind', 'service')->sole()->id;
    $this->post("/deliveries/{$handoverId}/cancel", ['reason' => 'Serah terima salah catat'])->assertSessionHasNoErrors();
    expect(DB::table('delivery_lines')->where('project_item_id', $this->s->serviceItem->id)->count())->toBe(1);
    $rows = $this->s->project->items()->orderBy('position')->get()->map(fn ($i) => [
        'id' => $i->id, 'product_id' => $i->product_id, 'kind' => $i->kind, 'name' => $i->name, 'specification' => $i->specification,
        'quantity' => rtrim(rtrim($i->quantity, '0'), '.'), 'unit' => $i->unit, 'unit_price' => $i->unit_price,
    ])->all();
    $without = array_values(array_filter($rows, fn ($r) => $r['id'] !== $this->s->serviceItem->id));
    $this->put("/projects/{$this->s->project->id}/items", ['version' => $this->s->project->fresh()->version, 'tax_mode' => 'none', 'items' => $without])
        ->assertSessionHasErrors();
    expect($this->s->project->items()->count())->toBe(3);
})->group('T-DLV-01');
