<?php

use App\Domain\Projects\NextStep;
use App\Domain\Projects\ProjectStateBuilder;
use App\Models\Document;
use App\Models\Invoice;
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
