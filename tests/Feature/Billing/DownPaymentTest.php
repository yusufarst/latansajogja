<?php

use App\Models\Document;
use App\Models\Invoice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\BillingActions;
use Tests\Support\DeliveryActions;
use Tests\Support\DeliveryScenario;

/*
 * T-INV-01 a down payment (a Termin before the deliveries) is deducted from the Per pengiriman invoices that follow it
 * (JOGJA-GAP-003, decision J-04 option A): each one carries a line *Dikurangi uang muka* of the down payment's share of what
 * it bills (a 30% down payment leaves each delivery billed at 70%), the delivery that completes the project deducts what is
 * left, the project-value cap counts the net share and PPN is charged only on the net, so never twice.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make();
    // Goods only: the two laptops and the printer, Rp 15.000.000 before PPN.
    DB::table('project_items')->where('id', $this->s->serviceItem->id)->delete();
    BillingActions::prepare($this->s, 'exclusive');
    $this->actingAs($this->s->owner);
    DeliveryActions::stock();
});

function deductions(Invoice $invoice): int
{
    return (int) DB::table('invoice_lines')->where('invoice_id', $invoice->id)->whereNotNull('applies_invoice_id')->sum('amount');
}

test('the delivery of the whole project after a 30% down payment is billed at the remaining 70%, not refused by the cap', function () {
    $dp = BillingActions::final(['kind' => 'termin', 'termin_percent' => '30']);
    $dpDoc = BillingActions::document($dp, 'INV');
    expect([$dp->subtotal, $dp->ppn, $dp->total])->toBe([4_500_000, 540_000, 5_040_000]);

    $delivery = DeliveryActions::sent();
    DeliveryActions::receive($delivery)->assertSessionHasNoErrors();
    // Before JOGJA-GAP-003 this was refused: 4.500.000 + 15.000.000 exceeds the project value.
    $invoice = BillingActions::draft(['kind' => 'per_delivery', 'delivery_ids' => [$delivery->id]]);

    $line = DB::table('invoice_lines')->where('invoice_id', $invoice->id)->whereNotNull('applies_invoice_id')->sole();
    expect((int) $line->applies_invoice_id)->toBe($dp->id)->and((int) $line->amount)->toBe(-4_500_000)->and($line->project_item_id)->toBeNull()
        ->and($line->description)->toBe("Dikurangi uang muka Termin 1 ({$dpDoc->number})")
        ->and([$invoice->subtotal, $invoice->ppn, $invoice->total])->toBe([10_500_000, 1_260_000, 11_760_000]);

    BillingActions::finalizeDocument(BillingActions::document($invoice, 'INV'))->assertOk();
    $snapshot = BillingActions::document($invoice, 'INV')->fresh()->snapshot;
    expect(collect($snapshot['lines'])->pluck('amount')->all())->toContain(-4_500_000)->and($snapshot['totals']['total'])->toBe(11_760_000);

    // No double PPN: both invoices together bill the project value once, with 12% PPN on it once.
    $finals = Invoice::query()->where('status', 'final')->get();
    expect((int) $finals->sum(fn ($i) => $i->total - $i->ppn))->toBe(15_000_000)->and((int) $finals->sum('ppn'))->toBe(1_800_000);

    // The Kuitansi follows the net total.
    $this->post("/projects/{$this->s->project->id}/documents", ['type' => 'KW', 'source_type' => 'invoice', 'source_id' => $invoice->id, 'client_uuid' => (string) Str::uuid()])
        ->assertSessionHasNoErrors();
    $kw = Document::query()->where('type', 'KW')->where('source_id', $invoice->id)->sole();
    BillingActions::finalizeDocument($kw)->assertOk();
    expect($kw->fresh()->snapshot['amount']['total'])->toBe(11_760_000);

    // The down payment is applied: it cannot be voided while an invoice deducts it.
    $this->post("/documents/{$dpDoc->id}/void", ['reason' => 'Uang muka dibatalkan klien.'])->assertSessionHasErrors();
    expect($dp->fresh()->status)->toBe('final');
})->group('T-INV-01');

test('partial deliveries each deduct the down payment share and the completing delivery deducts what is left', function () {
    $dp = BillingActions::final(['kind' => 'termin', 'termin_percent' => '30']);

    // One laptop (Rp 5.000.000): 30% of it is deducted.
    $first = DeliveryActions::sent([], [['project_item_id' => $this->s->laptopItem->id, 'quantity' => '1', 'source' => 'stock', 'serial_numbers' => 'SN-001']]);
    DeliveryActions::receive($first)->assertSessionHasNoErrors();
    $a = BillingActions::final(['kind' => 'per_delivery', 'delivery_ids' => [$first->id]]);
    expect(deductions($a))->toBe(-1_500_000)->and([$a->subtotal, $a->total])->toBe([3_500_000, 3_920_000]);

    // The rest completes the project: the open Rp 3.000.000 is deducted.
    $rest = DeliveryActions::sent([], [
        ['project_item_id' => $this->s->laptopItem->id, 'quantity' => '1', 'source' => 'stock', 'serial_numbers' => 'SN-002'],
        ['project_item_id' => $this->s->printerItem->id, 'quantity' => '1', 'source' => 'direct'],
    ]);
    DeliveryActions::receive($rest)->assertSessionHasNoErrors();
    $b = BillingActions::final(['kind' => 'per_delivery', 'delivery_ids' => [$rest->id]]);
    expect(deductions($b))->toBe(-3_000_000)->and($b->subtotal)->toBe(7_000_000);

    expect((int) Invoice::query()->where('status', 'final')->get()->sum(fn ($i) => $i->total - $i->ppn))->toBe(15_000_000)
        ->and((int) DB::table('invoice_lines')->where('applies_invoice_id', $dp->id)->sum('amount'))->toBe(-4_500_000);
})->group('T-INV-01');

test('without a down payment nothing is deducted and a void invoice no longer counts its deduction', function () {
    $delivery = DeliveryActions::sent([], [['project_item_id' => $this->s->printerItem->id, 'quantity' => '1', 'source' => 'direct']]);
    DeliveryActions::receive($delivery)->assertSessionHasNoErrors();
    $plain = BillingActions::draft(['kind' => 'per_delivery', 'delivery_ids' => [$delivery->id]]);
    expect(deductions($plain))->toBe(0)->and($plain->subtotal)->toBe(5_000_000);
    $this->delete("/invoices/{$plain->id}")->assertSessionHasNoErrors();

    // A draft down payment is not deducted: only a final one has been billed.
    BillingActions::draft(['kind' => 'termin', 'termin_percent' => '10']);
    $again = BillingActions::draft(['kind' => 'per_delivery', 'delivery_ids' => [$delivery->id]]);
    expect(deductions($again))->toBe(0);
})->group('T-INV-01');
