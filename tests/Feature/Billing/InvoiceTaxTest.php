<?php

use App\Domain\Billing\InvoiceBuilder;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\BillingActions;
use Tests\Support\DeliveryActions;
use Tests\Support\DeliveryScenario;

/*
 * T-INV-03 invoice money: the tax of BR-22 per document under the company settings effective on the document date, frozen
 * when the invoice is finalized (BR-62), the same figures on Invoice and Nota, terbilang and the totals the database accepts (S11).
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make();
    $this->bank = null;
});

/** The scenario company with a bank account and tax settings of the given DPP factor; the project uses the given mode. */
function taxed(string $mode, int $numerator = 1, int $denominator = 1, string $rate = '12.00'): void
{
    $s = test()->s;
    BillingActions::prepare($s, 'none');
    BillingActions::tax($s, $mode, '2026-01-01', $rate, $numerator, $denominator);
    $s->project->forceFill(['tax_mode' => $mode])->save();
    test()->actingAs($s->owner);
}

test('exclusive: DPP is the factor of the subtotal and PPN a rate of the DPP, per document, rounded half up', function () {
    taxed('exclusive', 11, 12);
    $invoice = BillingActions::draft();
    // 20.000.000 x 11/12 = 18.333.333,33 -> 18.333.333; x 12% = 2.199.999,96 -> 2.200.000.
    expect($invoice->subtotal)->toBe(20_000_000)->and($invoice->dpp)->toBe(18_333_333)->and($invoice->ppn)->toBe(2_200_000)->and($invoice->total)->toBe(22_200_000);
})->group('T-INV-03');

test('tax is computed once per document, never per line', function () {
    taxed('exclusive');
    $client = Client::factory()->create(['name' => 'Klien Pembulatan', 'address' => 'Jl. Contoh No. 5', 'city' => 'Yogyakarta']);
    $project = Project::factory()->for($this->s->company)->for($client)->active()->withItems([
        ['Barang A', '1', 1_004, 'service'], ['Barang B', '1', 1_004, 'service'], ['Barang C', '1', 1_004, 'service'],
    ])->create(['tax_mode' => 'exclusive']);
    $this->post("/projects/{$project->id}/invoices", ['kind' => 'full', 'layout' => 'invoice', 'client_uuid' => (string) Str::uuid()])->assertSessionHasNoErrors();
    $invoice = Invoice::query()->where('project_id', $project->id)->sole();
    // 3.012 x 12% = 361,44 -> 361; each line alone would give 120 and 360 in all.
    expect($invoice->subtotal)->toBe(3_012)->and($invoice->ppn)->toBe(361)->and($invoice->total)->toBe(3_373);
})->group('T-INV-03');

test('inclusive: the total is the subtotal and the tax inside it is derived', function () {
    taxed('inclusive');
    $invoice = BillingActions::draft();
    // 20.000.000 / 1,12 = 17.857.142,86 -> 17.857.143 base; PPN 2.142.857.
    expect($invoice->total)->toBe(20_000_000)->and($invoice->subtotal)->toBe(20_000_000)->and($invoice->ppn)->toBe(2_142_857)->and($invoice->tax_mode->value)->toBe('inclusive');
})->group('T-INV-03');

test('without tax, or for a company that is not PKP, the invoice has no PPN', function () {
    BillingActions::prepare($this->s, 'none');
    $this->actingAs($this->s->owner);
    $none = BillingActions::draft();
    expect($none->ppn)->toBe(0)->and($none->dpp)->toBeNull()->and($none->total)->toBe(20_000_000)->and($none->tax_mode->value)->toBe('none');
})->group('T-INV-03');

test('the settings effective on the document date apply, and the figures are frozen when the invoice is finalized', function () {
    taxed('exclusive');
    $draft = BillingActions::draft(['kind' => 'termin', 'termin_percent' => '50']);
    expect($draft->ppn)->toBe(1_200_000);

    // The company raises its PPN rate from 12 June; the draft, dated 10 June, keeps the rate of its date.
    BillingActions::tax($this->s, 'exclusive', '2026-06-12', '15.00');
    $this->travelTo(CarbonImmutable::parse('2026-06-15 03:00:00', 'UTC'));
    $doc = BillingActions::document($draft, 'INV');
    BillingActions::finalizeDocument($doc)->assertOk();
    $final = $draft->fresh();
    expect($final->ppn)->toBe(1_200_000)->and($final->total)->toBe(11_200_000)->and($doc->fresh()->snapshot['tax']['ppn_rate'])->toBe('12.00');

    // A later invoice dated after the change uses the new rate, and the final one never moves.
    $next = BillingActions::draft(['kind' => 'termin', 'termin_percent' => '25']);
    expect($next->ppn)->toBe(750_000)->and($final->fresh()->ppn)->toBe(1_200_000);
})->group('T-INV-03');

test('a draft takes the settings of its document date when the date is changed before finalizing', function () {
    taxed('exclusive');
    BillingActions::tax($this->s, 'exclusive', '2026-06-12', '15.00');
    $draft = BillingActions::draft(['kind' => 'termin', 'termin_percent' => '50']);
    $this->travelTo(CarbonImmutable::parse('2026-06-15 03:00:00', 'UTC'));
    $doc = BillingActions::document($draft, 'INV');
    $this->patch("/documents/{$doc->id}", ['version' => $doc->version, 'document_date' => '2026-06-15', 'signatory_id' => $doc->signatory_id])->assertSessionHasNoErrors();
    BillingActions::finalizeDocument($doc)->assertOk();
    expect($draft->fresh()->ppn)->toBe(1_500_000)->and($draft->fresh()->total)->toBe(11_500_000);
})->group('T-INV-03');

test('the completing termin takes the exact remainder, component by component, under a DPP factor', function () {
    taxed('exclusive', 11, 12);
    $thirds = [BillingActions::draft(['kind' => 'termin', 'termin_percent' => '33.33']), BillingActions::draft(['kind' => 'termin', 'termin_percent' => '33.33'])];
    $last = BillingActions::draft(['kind' => 'termin', 'termin_percent' => '33.34']);
    $all = Invoice::query()->get();
    expect($all->sum('subtotal'))->toBe(20_000_000)->and($all->sum('dpp'))->toBe(18_333_333)->and($all->sum('ppn'))->toBe(2_200_000)->and($all->sum('total'))->toBe(22_200_000)
        ->and($thirds[0]->total + $thirds[1]->total + $last->total)->toBe(22_200_000);
})->group('T-INV-03');

test('Per pengiriman prices the delivered quantities at the project prices and adds the tax once', function () {
    taxed('exclusive');
    DeliveryActions::stock();
    $sent = DeliveryActions::sent();
    DeliveryActions::receive($sent)->assertSessionHasNoErrors();
    $invoice = BillingActions::draft(['kind' => 'per_delivery', 'delivery_ids' => [$sent->id]]);
    expect($invoice->subtotal)->toBe(15_000_000)->and($invoice->ppn)->toBe(1_800_000)->and($invoice->total)->toBe(16_800_000)
        ->and($invoice->lines->pluck('quantity')->all())->toBe(['2.000', '1.000']);
})->group('T-INV-03');

test('the Invoice document prints the terbilang of the total and shows the DPP only when the factor is not 1', function () {
    taxed('exclusive', 11, 12);
    $invoice = BillingActions::final();
    $snapshot = BillingActions::document($invoice, 'INV')->snapshot;
    expect($snapshot['totals']['terbilang'])->toBe('Dua puluh dua juta dua ratus ribu rupiah')->and($snapshot['totals']['shows_dpp'])->toBeTrue()
        ->and($snapshot['totals']['dpp'])->toBe(18_333_333)->and($snapshot['tax']['dpp_numerator'])->toBe(11)->and($snapshot['tax']['dpp_denominator'])->toBe(12);
})->group('T-INV-03');

test('the database refuses an invoice whose total does not follow its tax mode and a final invoice without a total', function () {
    taxed('exclusive');
    $invoice = BillingActions::draft();
    $refused = fn (Closure $statement) => expect(fn () => DB::transaction($statement))->toThrow(QueryException::class);
    $refused(fn () => DB::table('invoices')->where('id', $invoice->id)->update(['total' => 1]));
    $refused(fn () => DB::table('invoices')->where('id', $invoice->id)->update(['tax_mode' => 'none']));
    $refused(fn () => DB::table('invoices')->where('id', $invoice->id)->update(['subtotal' => -1, 'total' => -1 + $invoice->ppn]));
    expect($invoice->fresh()->total)->toBe(22_400_000);
})->group('T-INV-03');

test('percent text and parsing follow the form: a comma or a dot, two decimals', function () {
    expect(InvoiceBuilder::percent('33,5')->__toString())->toBe('33.5')->and(InvoiceBuilder::percent('100')->__toString())->toBe('100')
        ->and(InvoiceBuilder::percent(null))->toBeNull()->and(InvoiceBuilder::percentText('33.50'))->toBe('33,5')->and(InvoiceBuilder::percentText('100.00'))->toBe('100');
})->group('T-INV-03');
