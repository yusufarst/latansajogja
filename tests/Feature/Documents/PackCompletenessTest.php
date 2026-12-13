<?php

use App\Domain\Documents\DocumentPack;
use App\Domain\Projects\NextStep;
use App\Domain\Projects\ProjectStateBuilder;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\BillingActions;
use Tests\Support\DeliveryActions;
use Tests\Support\DeliveryScenario;

/*
 * The saved pack read once (A-DOC-01, BR-90): *Dokumen proyek* (S-28), the pack check of *Selesaikan proyek* (S-27) and
 * rule 11 of the next steps name the same gaps — an Invoice row answered by a Nota, a Kuitansi for every final invoice
 * and a BAST over every received delivery.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make();
    BillingActions::prepare($this->s, 'none');
    $this->actingAs($this->s->owner);
});

/** Saves the pack (A-DOC-01) without creating anything else. @param  list<string>  $types */
function savePack(array $types): void
{
    test()->s->project->forceFill(['pack' => ['types' => $types, 'uploads' => [], 'preset' => null]])->save();
}

/** The three readings of the pack: S-28's list, the completion check's detail and the rule-11 count. @return array{s28: list<string>, check: array<string, mixed>, home: int} */
function packReadings(): array
{
    $project = test()->s->project->fresh();
    $s28 = test()->get("/projects/{$project->id}/documents")->assertOk()->viewData('page')['props']['documents']['summary']['pack_missing'];
    $checks = collect(test()->get("/projects/{$project->id}/completion")->assertOk()->viewData('page')['props']['completion']['checks'])->keyBy('key');
    $state = ProjectStateBuilder::one($project);

    return ['s28' => array_column($s28, 'label'), 'check' => $checks['documents'], 'home' => $state->packMissing, 'step' => NextStep::evaluate($state)->rule];
}

test('a final Nota answers the Invoice row of the pack on S-28, in the completion check and on Beranda', function () {
    savePack(['INV']);
    BillingActions::final(['kind' => 'full', 'layout' => 'nota']);
    $r = packReadings();
    expect($r['s28'])->toBe([])->and($r['check']['ok'])->toBeTrue()->and($r['home'])->toBe(0)->and($r['step'])->not->toBe(11);
})->group('T-PRJ-03');

test('a Kuitansi is needed for every final invoice: one Kuitansi for two termins leaves the second named everywhere', function () {
    savePack(['KW']);
    $first = BillingActions::final(['kind' => 'termin', 'termin_percent' => '50']);
    BillingActions::final(['kind' => 'termin', 'termin_percent' => '50']);
    $this->post("/projects/{$this->s->project->id}/documents", ['type' => 'KW', 'source_id' => $first->id, 'client_uuid' => (string) Str::uuid()])->assertSessionHasNoErrors();
    $kw = Document::query()->where('type', 'KW')->sole();
    $this->postJson("/documents/{$kw->id}/finalize", ['version' => $kw->version, 'client_uuid' => (string) Str::uuid()])->assertOk();

    $r = packReadings();
    expect($r['s28'])->toBe(['Kuitansi (Termin 2)'])->and($r['check']['ok'])->toBeFalse()
        ->and($r['check']['detail'])->toBe('Belum final: Kuitansi (Termin 2).')->and($r['home'])->toBe(1);
})->group('T-PRJ-03');

test('a BAST must cover every received delivery: one BAST over one of two deliveries leaves the BAST named everywhere', function () {
    savePack(['BAST']);
    DeliveryActions::stock();
    $first = DeliveryActions::sent([], [['project_item_id' => $this->s->laptopItem->id, 'quantity' => '2', 'source' => 'stock', 'serial_numbers' => 'SN-001, SN-002']]);
    DeliveryActions::receive($first)->assertSessionHasNoErrors();
    $this->put("/projects/{$this->s->project->id}/facts", ['version' => $this->s->project->fresh()->version, 'facts' => [
        'location' => 'Gedung Rektorat, Jl. Tujuan No. 3',
        'receiver' => ['name' => 'Dra. Penerima Contoh', 'nip' => '198001012005011001', 'position' => 'Kepala Bagian Umum'],
    ]])->assertSessionHasNoErrors();
    $this->post("/projects/{$this->s->project->id}/documents", ['type' => 'BAST', 'client_uuid' => (string) Str::uuid()])->assertRedirect();
    $bast = Document::query()->where('type', 'BAST')->sole();
    $this->postJson("/documents/{$bast->id}/finalize", ['version' => $bast->version, 'client_uuid' => (string) Str::uuid()])->assertOk();
    expect(packReadings()['s28'])->toBe([]);

    $second = DeliveryActions::sent([], [['project_item_id' => $this->s->printerItem->id, 'quantity' => '1', 'source' => 'direct']]);
    DeliveryActions::receive($second)->assertSessionHasNoErrors();
    $r = packReadings();
    expect($r['s28'])->toBe(['BAST (1 pengiriman belum tercakup)'])->and($r['check']['ok'])->toBeFalse()
        ->and($r['check']['detail'])->toBe('Belum final: BAST (1 pengiriman belum tercakup).')
        ->and($r['home'])->toBe(1);
})->group('T-PRJ-03');

test('an SPP is not asked for an invoice with nothing left to pay, and is asked while something is', function () {
    savePack(['SPP']);
    $invoice = BillingActions::final(['kind' => 'full']);
    BillingActions::mark($invoice, ['billed_date' => '2026-06-10', 'due_date' => '2026-07-10'])->assertSessionHasNoErrors();
    expect(packReadings()['s28'])->toBe(['Surat Permintaan Pembayaran (Penuh)']);

    BillingActions::pay($invoice, ['cash_amount' => Invoice::query()->sole()->total, 'received_date' => '2026-06-10'])->assertSessionHasNoErrors();
    $r = packReadings();
    expect($r['s28'])->toBe([])->and($r['check']['ok'])->toBeTrue()->and($r['home'])->toBe(0);
    $rows = collect($this->get("/projects/{$this->s->project->id}/documents")->viewData('page')['props']['documents']['rows'])->where('type', 'SPP');
    expect($rows)->toBeEmpty();
})->group('T-PRJ-03');

/** A payment on the invoice (A-PAY-01), returned. @param  array<string, mixed>  $overrides */
function packPayment(Invoice $invoice, array $overrides = []): Payment
{
    BillingActions::pay($invoice, $overrides)->assertSessionHasNoErrors();

    return BillingActions::lastPayment();
}

/** A receipt of the payment made and finalized (A-PAY-04, A-DOC-06). */
function packReceipt(Payment $payment): Document
{
    test()->post("/payments/{$payment->id}/receipt", ['client_uuid' => (string) Str::uuid()])->assertSessionHasNoErrors();
    $receipt = Document::query()->where('type', 'KWP')->where('source_id', $payment->id)->orderByDesc('id')->firstOrFail();
    BillingActions::finalizeDocument($receipt)->assertOk();

    return $receipt->fresh();
}

test('T-KWP-04 a ticked Kuitansi Pembayaran is asked once per active payment with cash, and named the same everywhere', function () {
    savePack(['KWP']);
    $invoice = BillingActions::final(['kind' => 'full']);
    // A final invoice nobody paid yet has nothing to receipt: nothing is missing.
    $r = packReadings();
    expect($r['s28'])->toBe([])->and($r['check']['ok'])->toBeTrue()->and($r['home'])->toBe(0);

    $first = packPayment($invoice, ['cash_amount' => 6_000_000, 'received_date' => '2026-06-08']);
    $second = packPayment($invoice, ['cash_amount' => 4_000_000, 'received_date' => '2026-06-09']);
    $r = packReadings();
    expect($r['s28'])->toBe(['Kuitansi Pembayaran (Penuh, 08-06-2026, Rp 6.000.000)', 'Kuitansi Pembayaran (Penuh, 09-06-2026, Rp 4.000.000)'])
        ->and($r['check']['ok'])->toBeFalse()
        ->and($r['check']['detail'])->toBe('Belum final: Kuitansi Pembayaran (Penuh, 08-06-2026, Rp 6.000.000), Kuitansi Pembayaran (Penuh, 09-06-2026, Rp 4.000.000).')
        ->and($r['home'])->toBe(2);

    // A draft receipt is not final: the payment is still named.
    $this->post("/payments/{$first->id}/receipt", ['client_uuid' => (string) Str::uuid()])->assertSessionHasNoErrors();
    expect(packReadings()['home'])->toBe(2);

    packReceipt($second);
    $r = packReadings();
    expect($r['s28'])->toBe(['Kuitansi Pembayaran (Penuh, 08-06-2026, Rp 6.000.000)'])->and($r['home'])->toBe(1);

    BillingActions::finalizeDocument(Document::query()->where('type', 'KWP')->where('source_id', $first->id)->sole())->assertOk();
    $r = packReadings();
    expect($r['s28'])->toBe([])->and($r['check']['ok'])->toBeTrue()->and($r['home'])->toBe(0)->and($r['step'])->not->toBe(11);
})->group('T-KWP-04', 'T-PRJ-03');

test('T-KWP-04 a voided payment, a payment without cash and a voided receipt of a live payment are handled: only live cash payments need a final receipt', function () {
    savePack(['KWP']);
    $invoice = BillingActions::final(['kind' => 'full']);
    $wrong = packPayment($invoice, ['cash_amount' => 6_000_000]);
    $deductionOnly = packPayment($invoice, ['cash_amount' => 0, 'deductions' => [['type' => 'pph_23', 'amount' => 120_000]]]);
    expect(packReadings()['s28'])->toHaveCount(1);

    // The payment is voided: it requires nothing, and its voided receipt answers nothing either.
    $this->post("/payments/{$wrong->id}/void", ['reason' => 'Salah mencatat nominal.'])->assertSessionHasNoErrors();
    expect(packReadings()['s28'])->toBe([])->and(packReadings()['check']['ok'])->toBeTrue();

    $live = packPayment($invoice, ['cash_amount' => 4_000_000]);
    $receipt = packReceipt($live);
    expect(packReadings()['s28'])->toBe([]);
    // The receipt of a live payment is voided on its own: the payment needs a final one again.
    $this->post("/documents/{$receipt->id}/void", ['reason' => 'Dibuat atas pembayaran yang keliru dipilih.'])->assertSessionHasNoErrors();
    expect(packReadings()['s28'])->toBe(['Kuitansi Pembayaran (Penuh, 10-06-2026, Rp 4.000.000)'])->and($deductionOnly->fresh()->status)->toBe('active');
})->group('T-KWP-04', 'T-PRJ-03');

test('T-KWP-04 a project whose pack does not tick the receipt asks for none, whatever its payments', function () {
    $invoice = BillingActions::final(['kind' => 'full']);
    packPayment($invoice, ['cash_amount' => 6_000_000]);
    foreach ([['KW'], ['INV', 'KW', 'LKW', 'SPP'], ['PNW', 'SJ', 'INV', 'KW']] as $types) {
        savePack($types);
        expect(array_filter(packReadings()['s28'], fn (string $label) => str_starts_with($label, 'Kuitansi Pembayaran')))->toBe([]);
    }
    // The presets of docs/09 §7 stay as they were: none of them asks for the receipt.
    foreach (DocumentPack::PRESETS as $preset) {
        expect($preset['types'])->not->toContain('KWP');
    }
    expect(DocumentPack::GROUPS['billing']['types'])->toContain('KWP');
})->group('T-KWP-04', 'T-PRJ-03');

test('T-KWP-04 Selesaikan proyek follows the chosen pack: with the receipt ticked, a paid project completes only with its final receipts', function () {
    savePack(['INV', 'KWP']);
    $invoice = BillingActions::final(['kind' => 'full']);
    BillingActions::mark($invoice, ['billed_date' => '2026-06-10', 'due_date' => '2026-07-10'])->assertSessionHasNoErrors();
    $first = packPayment($invoice, ['cash_amount' => 12_000_000]);
    $second = packPayment($invoice, ['cash_amount' => 8_000_000]);
    $checks = fn () => collect($this->get("/projects/{$this->s->project->id}/completion")->viewData('page')['props']['completion']['checks'])->keyBy('key');
    expect($checks()['settled']['ok'])->toBeTrue()->and($checks()['documents']['ok'])->toBeFalse()
        ->and($checks()['documents']['detail'])->toContain('Kuitansi Pembayaran');

    packReceipt($first);
    packReceipt($second);
    expect($checks()['documents']['ok'])->toBeTrue();
})->group('T-KWP-04');
