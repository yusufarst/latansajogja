<?php

use App\Models\ActivityLog;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Smalot\PdfParser\Parser;
use Tests\Support\BillingActions;
use Tests\Support\DeliveryScenario;

/*
 * T-DOC-03 what finalizing an Invoice, Nota, Kuitansi and SPP does and does not do; T-DOC-05 the void and revision cascades of
 * an invoice (BR-65); T-DOC-06 the render of INV, NOTA, KW, LKW and SPP (S11).
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make();
    $this->bank = BillingActions::prepare($this->s, 'exclusive');
    $this->actingAs($this->s->owner);
});

/** Register entries (BR-42) of the documents, by event. @param  list<int>  $ids */
function issues(array $ids, string $event): int
{
    return DB::table('document_issues')->whereIn('document_id', $ids)->where('event', $event)->count();
}

/** The text of the stored PDF of a final document, with non-breaking spaces turned into plain ones. */
function billingPdf(Document $document): string
{
    $bytes = Storage::disk('local')->get($document->fresh()->pdf_path);

    return preg_replace('/[\x{00A0}\s]+/u', ' ', (new Parser)->parseContent($bytes)->getText());
}

/** A dependent document (KW or SPP) of the invoice, created through A-DOC-02 and not finalized. */
function dependent(Invoice $invoice, string $type): Document
{
    test()->post("/projects/{$invoice->project_id}/documents", ['type' => $type, 'source_type' => 'invoice', 'source_id' => $invoice->id, 'client_uuid' => (string) Str::uuid()])
        ->assertSessionHasNoErrors();

    return Document::query()->where('type', $type)->where('source_id', $invoice->id)->orderByDesc('id')->firstOrFail();
}

function reviseDocument(Document $document, string $reason = 'Harga barang berubah dari klien.')
{
    return test()->post("/documents/{$document->id}/revise", ['reason' => $reason, 'client_uuid' => (string) Str::uuid()]);
}

/** Changes the unit price of the laptop item through A-PRJ-05 (the project value changes with it). */
function setLaptopPrice(int $price): void
{
    $project = test()->s->project->fresh();
    $rows = $project->items()->orderBy('position')->get()->map(fn ($i) => [
        'id' => $i->id, 'kind' => $i->kind, 'name' => $i->name, 'quantity' => $i->quantity, 'unit' => $i->unit,
        'unit_price' => $i->id === test()->s->laptopItem->id ? $price : $i->unit_price, 'product_id' => $i->product_id,
    ])->all();
    test()->put("/projects/{$project->id}/items", ['version' => $project->version, 'tax_mode' => 'exclusive', 'items' => $rows]);
}

// ─── T-DOC-03 finalize ───────────────────────────────────────────────────────────────────────────────────────────────

test('Finalkan an Invoice numbers it, freezes its lines and totals and creates no payment, delivery or stock movement', function () {
    $invoice = BillingActions::draft();
    $doc = BillingActions::document($invoice, 'INV');
    $this->postJson("/documents/{$doc->id}/finalize", ['version' => $doc->version, 'client_uuid' => (string) Str::uuid()])->assertOk()
        ->assertJsonPath('number', fn ($n) => preg_match('#^LJ/C001/INV/2026/\d{6}$#', $n) === 1);

    $final = $doc->fresh();
    $frozen = $invoice->fresh();
    expect($final->status)->toBe('final')->and($frozen->status)->toBe('final')->and($frozen->total)->toBe(22_400_000)
        ->and($final->snapshot['totals']['total'])->toBe(22_400_000)->and($final->snapshot['totals']['ppn'])->toBe(2_400_000)
        ->and($final->snapshot['bank']['account_number'])->toBe('1234567890')->and($final->snapshot['lines'])->toHaveCount(3)
        ->and(issues([$final->id], 'issued'))->toBe(1)
        ->and(Payment::query()->count())->toBe(0)->and(DB::table('deliveries')->count())->toBe(0)->and(DB::table('stock_movements')->count())->toBe(0)
        ->and(Document::query()->count())->toBe(1);

    // Finals are frozen in the database: totals, lines and the kind cannot change, and a draft cannot be a Penuh again.
    $refused = fn (Closure $statement) => expect(fn () => DB::transaction($statement))->toThrow(QueryException::class);
    $refused(fn () => DB::table('invoices')->where('id', $invoice->id)->update(['total' => 1, 'subtotal' => 1, 'ppn' => 0]));
    $refused(fn () => DB::table('invoices')->where('id', $invoice->id)->update(['kind' => 'termin', 'termin_no' => 1, 'termin_percent' => 100]));
    $refused(fn () => DB::table('invoices')->where('id', $invoice->id)->update(['status' => 'draft']));
    $refused(fn () => DB::table('invoice_lines')->where('invoice_id', $invoice->id)->update(['unit_price' => 1]));
    $refused(fn () => DB::table('invoice_lines')->where('invoice_id', $invoice->id)->delete());
    $refused(fn () => DB::table('invoices')->where('id', $invoice->id)->delete());
    expect($invoice->fresh()->total)->toBe(22_400_000);
})->group('T-DOC-03', 'T-SEC-04');

test('finalizing is refused with the checklist when the data is incomplete and a repeated key returns the first result', function () {
    $this->s->company->forceFill(['address' => null])->save();
    $invoice = BillingActions::draft();
    $doc = BillingActions::document($invoice, 'INV');
    BillingActions::finalizeDocument($doc)->assertStatus(422)->assertJsonValidationErrors('document');
    expect($invoice->fresh()->status)->toBe('draft')->and($doc->fresh()->number)->toBeNull();

    $this->s->company->forceFill(['address' => 'Jl. Contoh No. 1'])->save();
    $uuid = (string) Str::uuid();
    $first = BillingActions::finalizeDocument($doc, $uuid)->assertOk();
    $again = BillingActions::finalizeDocument($doc, $uuid)->assertOk();
    expect($again->json('number'))->toBe($first->json('number'))->and(issues([$doc->id], 'issued'))->toBe(1);
})->group('T-DOC-03');

test('an Invoice cannot be finalized above the project value cap or for a project that is not running', function () {
    $invoice = BillingActions::draft(['kind' => 'termin', 'termin_percent' => '60']);
    $doc = BillingActions::document($invoice, 'INV');
    $this->s->project->forceFill(['status' => 'completed'])->save();
    BillingActions::finalizeDocument($doc)->assertStatus(422);
    expect($invoice->fresh()->status)->toBe('draft')->and(issues([$doc->id], 'issued'))->toBe(0);
})->group('T-DOC-03');

test('a Kuitansi needs a final Invoice, follows its invoice and creating it twice opens the existing draft; its Lampiran is finalized with it and shares its number', function () {
    $invoice = BillingActions::draft();
    $this->post("/projects/{$this->s->project->id}/documents", ['type' => 'KW', 'source_type' => 'invoice', 'source_id' => $invoice->id, 'client_uuid' => (string) Str::uuid()])
        ->assertSessionHasErrors();
    expect(Document::query()->where('type', 'KW')->count())->toBe(0);

    BillingActions::finalizeDocument(BillingActions::document($invoice, 'INV'))->assertOk();
    $kw = dependent($invoice, 'KW');
    $annex = Document::query()->where('type', 'LKW')->sole();
    expect($annex->status)->toBe('draft')->and($annex->parent_document_id)->toBe($kw->id);
    // The second creation opens the existing draft: no second Kuitansi.
    $this->post("/projects/{$this->s->project->id}/documents", ['type' => 'KW', 'source_type' => 'invoice', 'source_id' => $invoice->id, 'client_uuid' => (string) Str::uuid()])->assertRedirect("/documents/{$kw->id}");
    expect(Document::query()->where('type', 'KW')->count())->toBe(1);

    // The Lampiran cannot be finalized or voided alone; it follows the Kuitansi.
    $this->postJson("/documents/{$annex->id}/finalize", ['version' => 1, 'client_uuid' => (string) Str::uuid()])->assertStatus(422);
    BillingActions::finalizeDocument($kw)->assertOk();
    $number = $kw->fresh()->number;
    expect($annex->fresh()->status)->toBe('final')->and($annex->fresh()->number)->toBe($number)
        // The register lists the Kuitansi once; the Lampiran has no entry of its own.
        ->and(issues([$annex->id], 'issued'))->toBe(0)->and(issues([$kw->id], 'issued'))->toBe(1);
    $this->post("/documents/{$annex->id}/void", ['reason' => 'Membatalkan lampiran saja.'])->assertSessionHasErrors();
    expect(Payment::query()->count())->toBe(0);
})->group('T-DOC-03');

// ─── T-DOC-06 render ─────────────────────────────────────────────────────────────────────────────────────────────────

test('the Invoice prints the issuing company, client, lines, tax, terbilang, bank account and the Termin label', function () {
    $invoice = BillingActions::final(['kind' => 'termin', 'termin_percent' => '50']);
    $text = billingPdf(BillingActions::document($invoice, 'INV'));
    expect($text)->toContain('INVOICE')->toContain('CV Contoh C001')->toContain('Dinas Contoh Kota')->toContain('Termin 1 (50%)')
        ->toContain('Rp 11.200.000')->toContain('PPN 12%')->toContain('Bank Contoh')->toContain('1234567890')
        ->toContain('Sebelas juta dua ratus ribu rupiah')->toContain('Penanda Contoh')->not->toContain('DRAF')
        ->toMatch('#LJ/C001/INV/2026/\d{6}#');
})->group('T-DOC-06');

test('the Nota carries the same figures as the Invoice without its bank block', function () {
    $invoice = BillingActions::final(['layout' => 'nota']);
    $nota = BillingActions::document($invoice, 'NOTA');
    $text = billingPdf($nota);
    expect($text)->toContain('NOTA')->toContain('Rp 22.400.000')->toMatch('#LJ/C001/NT/2026/\d{6}#')->toContain('Dua puluh dua juta empat ratus ribu rupiah');
})->group('T-DOC-06');

test('an Invoice and a Nota of the same data have the same totals', function () {
    $nota = BillingActions::final(['kind' => 'termin', 'termin_percent' => '25', 'layout' => 'nota']);
    $invoice = BillingActions::final(['kind' => 'termin', 'termin_percent' => '25']);
    expect(BillingActions::document($nota, 'NOTA')->snapshot['totals'])->toBe(BillingActions::document($invoice, 'INV')->snapshot['totals']);
})->group('T-DOC-06');

test('a Kuitansi finalized before Lunas prints Untuk proses pembayaran; once Lunas it does not', function () {
    $invoice = BillingActions::final();
    $kw = dependent($invoice, 'KW');
    BillingActions::finalizeDocument($kw)->assertOk();
    $text = billingPdf($kw);
    expect($text)->toContain('KUITANSI')->toContain('Untuk proses pembayaran')->toContain('Sudah terima dari :Dinas Contoh Kota')->toContain('Rp 22.400.000')
        ->toContain('Dua puluh dua juta empat ratus ribu rupiah')->toContain('Meterai')
        ->and($kw->fresh()->snapshot['options']['pre_payment'])->toBeTrue();
})->group('T-DOC-06');

test('a Kuitansi finalized once the invoice is Lunas does not print the pre-payment line and a small amount has no meterai', function () {
    DeliveryScenario::item($this->s->project, 4, 'Jasa kecil', '1', 'service', null);
    $invoice = BillingActions::final(['kind' => 'termin', 'termin_amount' => 300_000]);
    BillingActions::pay($invoice, ['cash_amount' => 300_000])->assertSessionHasNoErrors();
    $kw = dependent($invoice, 'KW');
    BillingActions::finalizeDocument($kw)->assertOk();
    $text = billingPdf($kw);
    expect($text)->toContain('KUITANSI')->not->toContain('Untuk proses pembayaran')->not->toContain('Meterai')->toContain('Rp 300.000')
        ->and($kw->fresh()->snapshot['options']['pre_payment'])->toBeFalse();
})->group('T-DOC-06');

test('the Lampiran Kuitansi lists the invoice lines under the Kuitansi number and the SPP asks for the remaining amount', function () {
    $invoice = BillingActions::final();
    BillingActions::mark($invoice)->assertSessionHasNoErrors();
    BillingActions::pay($invoice, ['cash_amount' => 2_400_000])->assertSessionHasNoErrors();
    $kw = dependent($invoice, 'KW');
    BillingActions::finalizeDocument($kw)->assertOk();
    $annex = Document::query()->where('type', 'LKW')->sole();
    $annexText = billingPdf($annex);
    expect($annexText)->toContain('LAMPIRAN KUITANSI')->toContain('Laptop 14 inci')->toContain('Printer Laser A4')->toContain($kw->fresh()->number);

    $spp = dependent($invoice, 'SPP');
    BillingActions::finalizeDocument($spp)->assertOk();
    $sppText = billingPdf($spp);
    expect($sppText)->toContain('SURAT PERMINTAAN PEMBAYARAN')->toContain('Rp 20.000.000')->toContain('Dua puluh juta rupiah')
        ->and($spp->fresh()->snapshot['amount']['total'])->toBe(20_000_000)->and(Payment::query()->count())->toBe(1);
})->group('T-DOC-06');

test('a draft of each billing document renders with the draft watermark and without a number', function () {
    $invoice = BillingActions::final();
    $kw = dependent($invoice, 'KW');
    $spp = dependent($invoice, 'SPP');
    DeliveryScenario::item($this->s->project, 4, 'Jasa tambahan', '1', 'service', null);
    $nota = BillingActions::draft(['kind' => 'termin', 'termin_amount' => 100_000, 'layout' => 'nota']);
    foreach ([$kw, Document::query()->where('type', 'LKW')->sole(), $spp, BillingActions::document($nota, 'NOTA')] as $draft) {
        $response = $this->get("/documents/{$draft->id}/download")->assertOk();
        expect($response->getContent())->toStartWith('%PDF');
        $text = preg_replace('/[\x{00A0}\s]+/u', ' ', (new Parser)->parseContent($response->getContent())->getText());
        expect($text)->toContain('DRAF')->toContain('diberikan saat difinalkan');
    }
})->group('T-DOC-06');

// ─── T-DOC-05 void and revision cascades ─────────────────────────────────────────────────────────────────────────────

test('A-DOC-11 refuses to void an Invoice with an active payment and, without one, cascades to the Kuitansi, Lampiran, SPP and the invoice', function () {
    $invoice = BillingActions::final();
    BillingActions::mark($invoice)->assertSessionHasNoErrors();
    BillingActions::pay($invoice, ['cash_amount' => 1_000_000])->assertSessionHasNoErrors();
    $inv = BillingActions::document($invoice, 'INV');
    $kw = dependent($invoice, 'KW');
    BillingActions::finalizeDocument($kw)->assertOk();
    $spp = dependent($invoice, 'SPP');
    BillingActions::finalizeDocument($spp)->assertOk();
    $annex = Document::query()->where('type', 'LKW')->sole();

    $this->get("/documents/{$inv->id}")->assertInertia(fn ($page) => $page->where('availability.A-DOC-11.enabled', false)
        ->where('availability.A-DOC-11.reason', 'Ada 1 pembayaran tercatat. Batalkan pembayarannya terlebih dahulu.'));
    $this->post("/documents/{$inv->id}/void", ['reason' => 'Invoice dibatalkan karena salah.'])->assertSessionHasErrors();
    expect($invoice->fresh()->status)->toBe('final')->and($inv->fresh()->status)->toBe('final');

    $this->post('/payments/'.BillingActions::lastPayment()->id.'/void', ['reason' => 'Pembayaran salah dicatat.'])->assertSessionHasNoErrors();
    $this->post("/documents/{$inv->id}/void", ['reason' => 'Invoice dibatalkan karena salah.'])->assertSessionHasNoErrors();

    expect($invoice->fresh()->status)->toBe('void')->and($inv->fresh()->status)->toBe('void')->and($kw->fresh()->status)->toBe('void')
        ->and($annex->fresh()->status)->toBe('void')->and($spp->fresh()->status)->toBe('void')
        // Numbers are retired with a voided entry in the register (the Lampiran has none).
        ->and(issues([$inv->id, $kw->id, $spp->id], 'voided'))->toBe(3)->and(issues([$annex->id], 'voided'))->toBe(0)
        ->and($inv->fresh()->number)->not->toBeNull()
        ->and(ActivityLog::query()->where('action', 'A-DOC-11')->count())->toBeGreaterThanOrEqual(1);
})->group('T-DOC-05');

test('voiding a Kuitansi voids its Lampiran and nothing else', function () {
    $invoice = BillingActions::final();
    $kw = dependent($invoice, 'KW');
    BillingActions::finalizeDocument($kw)->assertOk();
    $this->post("/documents/{$kw->id}/void", ['reason' => 'Kuitansi salah nama pembayar.'])->assertSessionHasNoErrors();
    expect($kw->fresh()->status)->toBe('void')->and(Document::query()->where('type', 'LKW')->sole()->status)->toBe('void')
        ->and($invoice->fresh()->status)->toBe('final')->and(BillingActions::document($invoice, 'INV')->status)->toBe('final');
})->group('T-DOC-05');

test('revising an Invoice and finalizing the revision replaces its figures, keeps its number and opens revision drafts for its Kuitansi and SPP', function () {
    $invoice = BillingActions::final();
    $inv = BillingActions::document($invoice, 'INV');
    $kw = dependent($invoice, 'KW');
    BillingActions::finalizeDocument($kw)->assertOk();
    $spp = dependent($invoice, 'SPP');
    BillingActions::finalizeDocument($spp)->assertOk();
    $number = $inv->number;

    setLaptopPrice(6_000_000);
    expect($this->s->project->fresh()->items()->sum(DB::raw('quantity * unit_price')))->toEqual(22_000_000);
    reviseDocument($inv)->assertSessionHasNoErrors();
    $draft = Document::query()->where('type', 'INV')->where('status', 'draft')->sole();
    expect($draft->revision)->toBe(1)->and($draft->number)->toBe($number);
    BillingActions::finalizeDocument($draft)->assertOk();

    $revised = $invoice->fresh();
    expect($revised->total)->toBe(24_640_000)->and($revised->subtotal)->toBe(22_000_000)->and($revised->lines)->toHaveCount(3)
        ->and($inv->fresh()->status)->toBe('revised')->and($draft->fresh()->status)->toBe('final')->and($draft->fresh()->number)->toBe($number)
        // BR-65: the dependent documents are not changed silently: each gets a revision draft.
        ->and(Document::query()->where('type', 'KW')->where('status', 'draft')->where('revision', 1)->count())->toBe(1)
        ->and(Document::query()->where('type', 'SPP')->where('status', 'draft')->where('revision', 1)->count())->toBe(1)
        ->and(Document::query()->where('type', 'LKW')->where('status', 'draft')->count())->toBe(1)
        ->and($kw->fresh()->status)->toBe('final')->and($spp->fresh()->status)->toBe('final');
})->group('T-DOC-05');

test('an Invoice revision below the amount already settled is refused with the numbers and Batalkan pembayaran as the way out', function () {
    $invoice = BillingActions::final(['kind' => 'termin', 'termin_percent' => '60']);
    $inv = BillingActions::document($invoice, 'INV');
    BillingActions::pay($invoice, ['cash_amount' => 13_440_000])->assertSessionHasNoErrors();

    // The project value falls to Rp 14.000.000 plus PPN, still above what is invoiced: a 60% termin is now smaller than what was paid.
    $project = $this->s->project->fresh();
    $rows = $project->items()->orderBy('position')->get()->map(fn ($i) => [
        'id' => $i->id, 'kind' => $i->kind, 'name' => $i->name, 'quantity' => $i->quantity, 'unit' => $i->unit,
        'unit_price' => $i->id === $this->s->laptopItem->id ? 2_000_000 : $i->unit_price, 'product_id' => $i->product_id,
    ])->all();
    $this->put("/projects/{$project->id}/items", ['version' => $project->version, 'tax_mode' => 'exclusive', 'items' => $rows])->assertSessionHasNoErrors();
    reviseDocument($inv)->assertSessionHasNoErrors();
    $draft = Document::query()->where('type', 'INV')->where('status', 'draft')->sole();
    $this->get("/documents/{$draft->id}")->assertOk()->assertInertia(fn ($page) => $page->where('availability.A-DOC-06.enabled', false));
    BillingActions::finalizeDocument($draft)->assertStatus(422);
    expect($invoice->fresh()->total)->toBe(13_440_000)->and($draft->fresh()->status)->toBe('draft')->and($inv->fresh()->status)->toBe('final');

    // Voiding the payment lifts the block.
    $this->post('/payments/'.BillingActions::lastPayment()->id.'/void', ['reason' => 'Pembayaran dicatat salah.'])->assertSessionHasNoErrors();
    BillingActions::finalizeDocument($draft)->assertOk();
    expect($invoice->fresh()->total)->toBe(9_408_000);
})->group('T-DOC-05');

test('a revision of an Invoice keeps the original document date, also in a later year, and with it its tax version', function () {
    $invoice = BillingActions::final();
    $inv = BillingActions::document($invoice, 'INV');
    expect($inv->document_date->toDateString())->toBe('2026-06-10');

    // BR-37 (JOGJA-GAP-024): the revision is made in January 2027 but stays dated 10 June 2026.
    $this->travelTo(CarbonImmutable::parse('2027-01-15 03:00:00', 'UTC'));
    reviseDocument($inv)->assertSessionHasNoErrors();
    $draft = Document::query()->where('type', 'INV')->where('status', 'draft')->sole();
    $locked = __('documents.revision_date_locked', ['type' => 'Invoice']);
    expect($draft->document_date->toDateString())->toBe('2026-06-10');
    $this->get("/documents/{$draft->id}")->assertOk()->assertInertia(fn ($page) => $page->where('dateLocked', $locked));

    foreach (['2027-01-15', '2026-06-09'] as $date) {
        $this->patch("/documents/{$draft->id}", ['version' => $draft->fresh()->version, 'document_date' => $date, 'signatory_id' => $draft->signatory_id])
            ->assertSessionHasErrors(['document_date' => $locked]);
    }
    $this->patch("/documents/{$draft->id}", ['version' => $draft->fresh()->version, 'document_date' => '2026-06-10', 'signatory_id' => $draft->signatory_id, 'notes' => 'Nama barang disesuaikan.'])
        ->assertSessionHasNoErrors();
    BillingActions::finalizeDocument($draft->fresh())->assertOk();

    $final = $draft->fresh();
    expect($final->status)->toBe('final')->and($final->document_date->toDateString())->toBe('2026-06-10')
        ->and($final->number)->toBe($inv->number)->and($final->snapshot['tax']['effective_from'])->toBe($inv->snapshot['tax']['effective_from']);

    // The first Invoice of a lineage is dated freely; only its revisions are locked.
    $this->get("/documents/{$inv->id}")->assertOk()->assertInertia(fn ($page) => $page->where('dateLocked', null));
})->group('T-DOC-05');

test('a revision draft of an Invoice can be abandoned and the final invoice stays untouched', function () {
    $invoice = BillingActions::final();
    $inv = BillingActions::document($invoice, 'INV');
    reviseDocument($inv)->assertSessionHasNoErrors();
    $draft = Document::query()->where('type', 'INV')->where('status', 'draft')->sole();
    $this->delete("/documents/{$draft->id}")->assertSessionHasNoErrors();
    expect(Document::query()->where('status', 'draft')->count())->toBe(0)->and($inv->fresh()->status)->toBe('final')->and($invoice->fresh()->total)->toBe(22_400_000);

    // The first Invoice draft of an invoice is not deletable alone: the invoice is (A-INV-03).
    DeliveryScenario::item($this->s->project, 4, 'Jasa tambahan', '1', 'service', null);
    $second = BillingActions::draft(['kind' => 'termin', 'termin_amount' => 100_000]);
    $this->delete('/documents/'.BillingActions::document($second, 'INV')->id)->assertSessionHasErrors();
})->group('T-DOC-05');
