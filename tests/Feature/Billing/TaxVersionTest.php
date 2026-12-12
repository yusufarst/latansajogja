<?php

use App\Domain\Documents\InvoiceSnapshot;
use App\Domain\Projects\ProjectProgress;
use App\Models\CompanyTaxSetting;
use App\Models\Invoice;
use App\Models\ProjectItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BillingActions;
use Tests\Support\DeliveryScenario;

/*
 * Invoices of one project taxed under different tax versions (BR-22, BR-23, BR-60, BR-61, BR-90). Each invoice keeps the
 * version of its own document date; the shares before PPN add up to the project subtotal (Rp 20.000.000 here).
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make();
    BillingActions::prepare($this->s, 'none');
    BillingActions::tax($this->s, 'exclusive', '2026-01-01', '12.00');
    $this->s->project->forceFill(['tax_mode' => 'exclusive'])->save();
    $this->actingAs($this->s->owner);
});

afterEach(fn () => ProjectProgress::fake());

/** A new tax version from 12 June, then the clock moves to 15 June. */
function newVersion(bool $pkp = true, string $rate = '12.00', int $numerator = 1, int $denominator = 1): void
{
    CompanyTaxSetting::query()->forceCreate([
        'company_id' => test()->s->company->id, 'effective_from' => '2026-06-12', 'is_pkp' => $pkp, 'ppn_rate' => $rate,
        'dpp_numerator' => $numerator, 'dpp_denominator' => $denominator, 'rounding' => 'half_up', 'created_by' => test()->s->owner->id,
    ]);
    test()->travelTo(CarbonImmutable::parse('2026-06-15 03:00:00', 'UTC'));
}

/** The PPN of BR-22 for an exclusive subtotal under a version: round(round(S × f) × r). */
function exclusivePpn(int $subtotal, string $rate, int $numerator = 1, int $denominator = 1): int
{
    $dpp = (int) round($subtotal * $numerator / $denominator);

    return (int) round($dpp * ((float) $rate) / 100);
}

/** The completing 50 % termin after a final 50 % termin under 12 %, finalized; returns both invoices. @return array{0: Invoice, 1: Invoice} */
function splitAcrossVersions(callable $change): array
{
    $first = BillingActions::final(['kind' => 'termin', 'termin_percent' => '50']);
    expect($first->ppn)->toBe(1_200_000);
    $change();
    $last = BillingActions::final(['kind' => 'termin', 'termin_percent' => '50']);

    return [$first, $last->fresh()];
}

test('a completing termin after a rate rise takes the PPN of its own version on what is left of the subtotal', function () {
    [$first, $last] = splitAcrossVersions(fn () => newVersion(rate: '15.00'));
    expect($last->subtotal)->toBe(10_000_000)->and($last->ppn)->toBe(1_500_000)->and($last->total)->toBe(11_500_000)
        ->and($last->ppn)->toBe(exclusivePpn($last->subtotal, '15.00'))
        ->and($first->subtotal + $last->subtotal)->toBe(20_000_000)
        ->and(BillingActions::document($last, 'INV')->snapshot['tax']['ppn_rate'])->toBe('15.00');
})->group('T-INV-03');

test('a completing termin after a rate cut takes the PPN of its own version on what is left of the subtotal', function () {
    [$first, $last] = splitAcrossVersions(fn () => newVersion(rate: '11.00'));
    expect($last->subtotal)->toBe(10_000_000)->and($last->ppn)->toBe(1_100_000)->and($last->total)->toBe(11_100_000)
        ->and($first->subtotal + $last->subtotal)->toBe(20_000_000);
})->group('T-INV-03');

test('a completing termin after the company stops being PKP bills the rest of the subtotal without PPN', function () {
    [$first, $last] = splitAcrossVersions(fn () => newVersion(pkp: false));
    expect($last->subtotal)->toBe(10_000_000)->and($last->ppn)->toBe(0)->and($last->dpp)->toBeNull()->and($last->total)->toBe(10_000_000)
        ->and($first->subtotal + $last->subtotal)->toBe(20_000_000);
})->group('T-INV-03');

test('a completing termin after the DPP factor changes to 11/12 uses the factor of its own version', function () {
    [$first, $last] = splitAcrossVersions(fn () => newVersion(numerator: 11, denominator: 12));
    // 10.000.000 x 11/12 = 9.166.666,67 -> 9.166.667; x 12% = 1.100.000,04 -> 1.100.000.
    expect($last->subtotal)->toBe(10_000_000)->and($last->dpp)->toBe(9_166_667)->and($last->ppn)->toBe(1_100_000)
        ->and($last->ppn)->toBe(exclusivePpn(10_000_000, '12.00', 11, 12))
        ->and($first->subtotal + $last->subtotal)->toBe(20_000_000);
})->group('T-INV-03');

test('an amount termin that completes the project after a rate change bills the rest of the subtotal under its own version', function () {
    $first = BillingActions::final(['kind' => 'termin', 'termin_percent' => '50']);
    newVersion(rate: '15.00');
    $last = BillingActions::final(['kind' => 'termin', 'termin_amount' => 11_500_000]);
    expect($last->total)->toBe(11_500_000)->and($last->ppn)->toBe(1_500_000)->and($last->total - $last->ppn + $first->subtotal)->toBe(20_000_000);
})->group('T-INV-03');

test('the document of a termin under another tax version than the earlier invoices carries a warning, and one version carries none', function () {
    $first = BillingActions::final(['kind' => 'termin', 'termin_percent' => '50']);
    $same = BillingActions::document($first, 'INV');
    expect(collect((new InvoiceSnapshot)->readiness($same, $same->snapshot)->warnings)->pluck('key')->all())->not->toContain('tax_version');

    newVersion(rate: '15.00');
    $draft = BillingActions::draft(['kind' => 'termin', 'termin_percent' => '50']);
    $document = BillingActions::document($draft, 'INV');
    $snapshot = (new InvoiceSnapshot)->build($document);
    expect(collect((new InvoiceSnapshot)->readiness($document, $snapshot)->warnings)->pluck('key')->all())->toContain('tax_version');
})->group('T-INV-03');

test('the project-value cap reads the subtotal: after a rate rise no termin may bill more than the subtotal left', function () {
    BillingActions::final(['kind' => 'termin', 'termin_percent' => '50']);
    newVersion(rate: '15.00');
    BillingActions::create(['kind' => 'termin', 'termin_percent' => '51'])->assertSessionHasErrors('termin_percent');
    BillingActions::create(['kind' => 'termin', 'termin_percent' => '50'])->assertSessionHasNoErrors();
    expect((int) Invoice::query()->sum('subtotal'))->toBe(20_000_000);
})->group('T-INV-01');

test('the project-value cap reads the subtotal: after a rate cut the rest of the subtotal can still be billed', function () {
    BillingActions::final(['kind' => 'termin', 'termin_percent' => '50']);
    newVersion(rate: '11.00');
    BillingActions::create(['kind' => 'termin', 'termin_percent' => '50'])->assertSessionHasNoErrors();
})->group('T-INV-01');

test('after a rate cut an item edit that keeps the subtotal is saved, and one below the billed subtotal is refused', function () {
    BillingActions::final(['kind' => 'full']);
    newVersion(rate: '11.00');
    $rows = ProjectItem::query()->where('project_id', $this->s->project->id)->orderBy('position')->get()
        ->map(fn (ProjectItem $i) => ['id' => $i->id, 'product_id' => $i->product_id, 'kind' => $i->kind, 'name' => $i->name, 'specification' => $i->specification, 'quantity' => (string) $i->quantity, 'unit' => $i->unit, 'unit_price' => $i->unit_price])->all();
    $rows[2]['name'] = 'Instalasi, pelatihan dan serah terima';
    $this->put("/projects/{$this->s->project->id}/items", ['version' => $this->s->project->fresh()->version, 'tax_mode' => 'exclusive', 'items' => $rows])->assertSessionHasNoErrors();

    $rows[2]['unit_price'] = 4_000_000;
    $this->put("/projects/{$this->s->project->id}/items", ['version' => $this->s->project->fresh()->version, 'tax_mode' => 'exclusive', 'items' => $rows])
        ->assertSessionHasErrors(['items' => 'Subtotal proyek Rp19.000.000 tidak boleh di bawah subtotal tagihan yang sudah dibuat (Rp20.000.000).']);
})->group('T-INV-01');

test('a fully billed project still passes the billing completion check after the tax rate rises or falls', function (string $rate) {
    ProjectProgress::fake(ProjectItem::query()->where('project_id', $this->s->project->id)->get()->mapWithKeys(fn (ProjectItem $i) => [$i->id => (string) $i->quantity])->all());
    BillingActions::final(['kind' => 'termin', 'termin_percent' => '50']);
    BillingActions::final(['kind' => 'termin', 'termin_percent' => '50']);
    $checks = fn () => collect($this->get("/projects/{$this->s->project->id}/completion")->assertOk()->viewData('page')['props']['completion']['checks'])->pluck('ok', 'key')->all();
    expect($checks()['invoiced'])->toBeTrue();

    newVersion(rate: $rate);
    expect($checks()['invoiced'])->toBeTrue();
})->with(['15.00', '11.00'])->group('T-PRJ-03');
