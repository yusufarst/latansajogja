<?php

use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Smalot\PdfParser\Parser;
use Tests\Support\BillingActions;
use Tests\Support\DeliveryScenario;

/*
 * JOGJA-GAP-021 *Kuitansi per pembayaran* (KWP, docs/09 §4.6a): every confirmed payment gets its own uniquely numbered
 * receipt, equal to the cash that arrived and linked to its invoice (T-KWP-01); a voided payment voids its receipt and no
 * number is reused (T-KWP-02); the invoice-level Kuitansi never doubles the value (T-KWP-03); the pack asks for one final
 * receipt per active payment with cash (T-KWP-04, in PackCompletenessTest); scope and permission (T-KWP-05).
 * The helpers carry the `kwp` prefix because Pest test files share one function namespace.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make();
    $this->bank = BillingActions::prepare($this->s, 'exclusive');
    $this->actingAs($this->s->owner);
    // A final invoice worth Rp 22.400.000 (Rp 20.000.000 plus PPN 12%).
    $this->invoice = BillingActions::final();
});

/** Records a payment on the scenario invoice and returns it. @param  array<string, mixed>  $overrides */
function kwpPay(array $overrides = [], ?Invoice $invoice = null): Payment
{
    BillingActions::pay($invoice ?? test()->invoice, $overrides)->assertSessionHasNoErrors();

    return BillingActions::lastPayment();
}

/** A-PAY-04 for a payment. */
function kwpCreate(Payment $payment, ?string $uuid = null): TestResponse
{
    return test()->post("/payments/{$payment->id}/receipt", ['client_uuid' => $uuid ?? (string) Str::uuid()]);
}

/** The newest receipt of a payment, whatever its state. */
function kwpOf(Payment $payment): ?Document
{
    return Document::query()->where('type', 'KWP')->where('source_type', 'payment')->where('source_id', $payment->id)->orderByDesc('id')->first();
}

/** A receipt made through A-PAY-04 and finalized. */
function kwpFinal(Payment $payment): Document
{
    kwpCreate($payment)->assertSessionHasNoErrors();
    $document = kwpOf($payment);
    BillingActions::finalizeDocument($document)->assertOk();

    return $document->fresh();
}

/** The text of the stored PDF of a final document, with non-breaking spaces turned into plain ones. */
function kwpPdf(Document $document): string
{
    $bytes = Storage::disk('local')->get($document->fresh()->pdf_path);

    return preg_replace('/[\x{00A0}\s]+/u', ' ', (new Parser)->parseContent($bytes)->getText());
}

/** A Kuitansi of the invoice made through A-DOC-02. */
function kwpKuitansi(Invoice $invoice): Document
{
    test()->post("/projects/{$invoice->project_id}/documents", ['type' => 'KW', 'source_id' => $invoice->id, 'client_uuid' => (string) Str::uuid()])
        ->assertSessionHasNoErrors();

    return Document::query()->where('type', 'KW')->where('source_id', $invoice->id)->orderByDesc('id')->firstOrFail();
}

function kwpIssues(array $ids, string $event): int
{
    return DB::table('document_issues')->whereIn('document_id', $ids)->where('event', $event)->count();
}

// ─── T-KWP-01 one receipt per confirmed payment ──────────────────────────────────────────────────────────────────────

test('two partial payments of one invoice get two receipts with their own increasing numbers and the cash of each payment in figures and words', function () {
    $first = kwpPay(['cash_amount' => 6_000_000, 'received_date' => '2026-06-08', 'method' => 'transfer', 'bank_account_id' => $this->bank->id, 'reference' => 'TRF-0001']);
    $second = kwpPay(['cash_amount' => 4_500_000, 'received_date' => '2026-06-09', 'deductions' => [['type' => 'pph_23', 'amount' => 90_000]]]);

    $a = kwpFinal($first);
    $b = kwpFinal($second);
    expect($a->number)->toMatch('#^LJ/C001/KWP/2026/\d{6}$#')->and($b->number)->toMatch('#^LJ/C001/KWP/2026/\d{6}$#')
        ->and($a->number)->not->toBe($b->number)->and($b->sequence)->toBeGreaterThan($a->sequence)
        ->and($a->number_code)->toBe('KWP')->and($a->source_type)->toBe('payment')->and($a->source_id)->toBe($first->id)
        ->and($a->snapshot['amount']['total'])->toBe(6_000_000)->and($a->snapshot['amount']['terbilang'])->toBe('Enam juta rupiah')
        ->and($b->snapshot['amount']['total'])->toBe(4_500_000)->and($b->snapshot['amount']['terbilang'])->toBe('Empat juta lima ratus ribu rupiah')
        ->and($a->snapshot['invoice']['number'])->toBe(BillingActions::document($this->invoice, 'INV')->number)
        ->and($a->snapshot['payment']['deductions'])->toBe([])
        ->and($b->snapshot['payment']['deductions'])->toBe([['type' => 'pph_23', 'label' => 'PPh 23', 'amount' => 90_000, 'reference' => null]])
        ->and($b->snapshot['payment']['settled'])->toBe(4_590_000)
        ->and(kwpIssues([$a->id, $b->id], 'issued'))->toBe(2);

    $textA = kwpPdf($a);
    expect($textA)->toContain('KUITANSI PEMBAYARAN')->toContain('Sudah terima dari :Dinas Contoh Kota')->toContain('Enam juta rupiah')->toContain('Rp 6.000.000')
        ->toContain($a->snapshot['invoice']['number'])->toContain('TRF-0001')->toContain('Meterai')
        ->not->toContain('Untuk proses pembayaran')->not->toContain('Rp 22.400.000');
    $textB = kwpPdf($b);
    expect($textB)->toContain('Empat juta lima ratus ribu rupiah')->toContain('Rp 4.500.000')->toContain('PPh 23')->toContain('Rp 90.000')
        ->toContain('Jumlah diselesaikan')->toContain('Rp 4.590.000')->not->toContain('Meterai')->not->toContain('Rp 22.400.000');
})->group('T-KWP-01');

test('creating a receipt twice opens the same draft and a repeated key returns the first result; one key belongs to one payment', function () {
    $first = kwpPay(['cash_amount' => 6_000_000]);
    $second = kwpPay(['cash_amount' => 1_000_000]);
    $uuid = (string) Str::uuid();

    kwpCreate($first, $uuid)->assertSessionHasNoErrors()->assertRedirect();
    $draft = kwpOf($first);
    expect($draft->status)->toBe('draft')->and($draft->number)->toBeNull()->and($draft->fields['payer'])->toBe('client');
    kwpCreate($first, $uuid)->assertRedirect("/documents/{$draft->id}");
    kwpCreate($first)->assertRedirect("/documents/{$draft->id}");
    expect(Document::query()->where('type', 'KWP')->count())->toBe(1);

    $this->postJson("/payments/{$second->id}/receipt", ['client_uuid' => $uuid])->assertStatus(409)->assertJsonPath('error.code', 'IDEMPOTENCY_MISMATCH');
    $this->postJson("/payments/{$first->id}/receipt", [])->assertStatus(422)->assertJsonValidationErrors('client_uuid');
    expect(Document::query()->where('type', 'KWP')->count())->toBe(1)
        ->and(ActivityLog::query()->where('action', 'A-PAY-04')->count())->toBe(1);
})->group('T-KWP-01');

test('a payment without cash cannot get a receipt: nothing arrived, so nothing is receipted', function () {
    kwpPay(['cash_amount' => 0, 'deductions' => [['type' => 'pph_23', 'amount' => 200_000]]]);
    $deductionOnly = BillingActions::lastPayment();
    kwpCreate($deductionOnly)->assertSessionHasErrors(['payment' => 'Pembayaran ini hanya berisi potongan, tidak ada uang yang diterima, jadi tidak ada yang dikuitansikan.']);

    // The payment made the invoice billed (BR-63), so the owner may write the remainder off.
    $this->post("/invoices/{$this->invoice->id}/write-off", ['client_uuid' => (string) Str::uuid(), 'reason' => 'Klien tidak dapat dihubungi lagi.'])->assertSessionHasNoErrors();
    $writeOff = Payment::query()->where('cash_amount', 0)->where('id', '<>', $deductionOnly->id)->sole();
    kwpCreate($writeOff)->assertSessionHasErrors('payment');
    expect(Document::query()->where('type', 'KWP')->count())->toBe(0);

    // The billing stage offers no button for a write-off and a disabled one with the reason for deductions only.
    $this->get("/projects/{$this->s->project->id}/billing")->assertInertia(fn ($page) => $page
        ->where('billing.invoices.0.payments.0.availability.A-PAY-04.enabled', false)
        ->where('billing.invoices.0.payments.0.availability.A-PAY-04.reason', 'Pembayaran ini hanya berisi potongan, tidak ada uang yang diterima, jadi tidak ada yang dikuitansikan.')
        ->where('billing.invoices.0.payments.1.availability.A-PAY-04.visible', false));
})->group('T-KWP-01');

test('a receipt is made only for an active payment of a final invoice of a project that is not cancelled', function () {
    $payment = kwpPay(['cash_amount' => 6_000_000]);
    $this->s->project->forceFill(['status' => 'cancelled', 'cancelled_at' => now(), 'cancel_reason' => 'Dibatalkan klien'])->save();
    kwpCreate($payment)->assertSessionHasErrors('payment');
    expect(Document::query()->where('type', 'KWP')->count())->toBe(0);
})->group('T-KWP-01');

test('finalizing a receipt records no money: payments, deductions, balances and statuses stay exactly as they were (BR-75)', function () {
    $payment = kwpPay(['cash_amount' => 6_000_000, 'deductions' => [['type' => 'biaya_bank', 'amount' => 6_500]]]);
    $snapshot = fn () => [
        DB::table('payments')->orderBy('id')->get()->all(), DB::table('payment_deductions')->orderBy('id')->get()->all(),
        DB::table('invoice_balances')->get()->all(), DB::table('invoices')->orderBy('id')->get()->all(),
        ActivityLog::query()->whereIn('action', ['A-PAY-01', 'A-PAY-02', 'A-PAY-03'])->count(),
    ];
    $before = $snapshot();

    kwpFinal($payment);
    expect($snapshot())->toEqual($before)->and(Payment::query()->count())->toBe(1);

    // Revising and voiding the receipt leave the payment alone too.
    $final = kwpOf($payment);
    $this->post("/documents/{$final->id}/revise", ['reason' => 'Penulisan nama pembayar disesuaikan.', 'client_uuid' => (string) Str::uuid()])->assertSessionHasNoErrors();
    expect($snapshot())->toEqual($before);
    $this->post("/documents/{$final->id}/void", ['reason' => 'Dibuat atas pembayaran yang keliru dipilih.'])->assertSessionHasNoErrors();
    expect($snapshot())->toEqual($before)->and($payment->fresh()->status)->toBe('active');
})->group('T-KWP-01', 'T-DOC-03');

test('a receipt is revised and voided like any document; voiding one leaves the payment active and a new receipt takes a new number', function () {
    $payment = kwpPay(['cash_amount' => 6_000_000]);
    $final = kwpFinal($payment);

    $this->post("/documents/{$final->id}/revise", ['reason' => 'Nama pembayar disesuaikan.', 'client_uuid' => (string) Str::uuid()])->assertSessionHasNoErrors();
    $revision = Document::query()->where('lineage_id', $final->lineage_id)->where('status', 'draft')->sole();
    BillingActions::finalizeDocument($revision)->assertOk();
    expect($revision->fresh()->number)->toBe($final->number)->and($revision->fresh()->revision)->toBe(1)->and($final->fresh()->status)->toBe('revised');

    $this->post("/documents/{$revision->id}/void", ['reason' => 'Dibuat atas pembayaran yang keliru dipilih.'])->assertSessionHasNoErrors();
    expect($revision->fresh()->status)->toBe('void')->and($payment->fresh()->status)->toBe('active');
    // The payment is still active, so it may get a new receipt: a new lineage with the next number.
    $again = kwpFinal($payment);
    expect($again->lineage_id)->not->toBe($final->lineage_id)->and($again->number)->not->toBe($final->number)->and($again->sequence)->toBeGreaterThan($final->sequence)
        ->and(kwpIssues([$revision->id], 'voided'))->toBe(1);
})->group('T-KWP-01', 'T-DOC-05');

test('the database allows one open first receipt and one current final receipt per payment', function () {
    $payment = kwpPay(['cash_amount' => 6_000_000]);
    kwpCreate($payment)->assertSessionHasNoErrors();
    $draft = kwpOf($payment);

    $twin = $draft->replicate()->forceFill(['lineage_id' => (string) Str::uuid(), 'client_uuid' => (string) Str::uuid()]);
    expect(fn () => DB::transaction(fn () => $twin->save()))->toThrow(QueryException::class);

    // The current final of a payment is unique too, like the one of a Kuitansi, an SPP or an Invoice of an invoice.
    $definition = fn (string $index) => DB::selectOne('select indexdef from pg_indexes where indexname = ?', [$index])->indexdef ?? '';
    expect($definition('documents_one_payment_draft'))->toContain('UNIQUE')->toContain("'payment'")
        ->and($definition('documents_one_payment_final'))->toContain('UNIQUE')->toContain("'payment'")->toContain("'final'");
})->group('T-KWP-01', 'T-SEC-04');

test('a receipt shows in the billing stage beside its payment, in the project documents and in the document list; a payment without one offers the button', function () {
    $first = kwpPay(['cash_amount' => 6_000_000, 'received_date' => '2026-06-08']);
    $second = kwpPay(['cash_amount' => 1_000_000, 'received_date' => '2026-06-09']);
    $final = kwpFinal($first);
    $project = $this->s->project;

    $this->get("/projects/{$project->id}/billing")->assertInertia(fn ($page) => $page
        ->where('billing.invoices.0.payments.0.id', $first->id)
        ->where('billing.invoices.0.payments.0.receipt.number', $final->number)
        ->where('billing.invoices.0.payments.0.receipt.status', 'final')
        ->where('billing.invoices.0.payments.0.receipt.type', 'KWP')
        ->where('billing.invoices.0.payments.0.availability.A-PAY-04.visible', false)
        ->where('billing.invoices.0.payments.1.id', $second->id)
        ->where('billing.invoices.0.payments.1.receipt', null)
        ->where('billing.invoices.0.payments.1.availability.A-PAY-04.visible', true)
        ->where('billing.invoices.0.payments.1.availability.A-PAY-04.enabled', true));

    $documents = $this->get("/projects/{$project->id}/documents")->viewData('page')['props']['documents'];
    $row = collect($documents['rows'])->firstWhere('type', 'KWP');
    expect($row['document']['number'])->toBe($final->number)->and($row['label'])->toBe('Kuitansi Pembayaran')->and($row['context'])->toBe('Penuh')
        ->and($documents['type_labels']['KWP'])->toBe('Kuitansi Pembayaran');
    $this->get('/documents?type=KWP')->assertInertia(fn ($page) => $page
        ->where('documents.data.0.number', $final->number)->where('documents.data.0.type_label', 'Kuitansi Pembayaran')->where('typeOptions.KWP', 'Kuitansi Pembayaran'));

    // Preview, download and the editor of the receipt behave like any document.
    $this->get("/documents/{$final->id}")->assertOk()->assertInertia(fn ($page) => $page->where('document.type', 'KWP')
        ->where('document.title', 'Kuitansi Pembayaran')->where('back.href', "/projects/{$project->id}/billing"));
    $this->get("/documents/{$final->id}/download")->assertOk()->assertHeader('content-type', 'application/pdf');
})->group('T-KWP-01', 'T-DOC-04');

test('the editor of a receipt draft saves its payer; the treasurer is the payer once chosen', function () {
    $payment = kwpPay(['cash_amount' => 6_000_000]);
    kwpCreate($payment)->assertSessionHasNoErrors();
    $draft = kwpOf($payment);
    $this->put("/projects/{$this->s->project->id}/facts", ['version' => $this->s->project->fresh()->version, 'facts' => [
        'treasurer' => ['name' => 'Bendahara Contoh', 'nip' => '198001012005011001', 'position' => 'Bendahara Pengeluaran'],
    ]])->assertSessionHasNoErrors();
    $this->patch("/documents/{$draft->id}", ['version' => $draft->version, 'document_date' => '2026-06-10', 'signatory_id' => $draft->signatory_id, 'payer' => 'treasurer'])
        ->assertSessionHasNoErrors();
    expect($draft->fresh()->fields['payer'])->toBe('treasurer');
    BillingActions::finalizeDocument($draft)->assertOk();
    expect($draft->fresh()->snapshot['payer']['name'])->toBe('Bendahara Contoh')->and(kwpPdf($draft))->toContain('Sudah terima dari :Bendahara Contoh');
})->group('T-KWP-01');

// ─── T-KWP-02 a voided payment voids its receipt; numbers are never reused ────────────────────────────────────────────

test('voiding a payment voids its final receipt with the number kept and deletes its draft; the voided receipt stays listed', function () {
    $paid = kwpPay(['cash_amount' => 6_000_000]);
    $open = kwpPay(['cash_amount' => 2_000_000]);
    $final = kwpFinal($paid);
    kwpCreate($open)->assertSessionHasNoErrors();
    $draft = kwpOf($open);

    $this->post("/payments/{$paid->id}/void", ['reason' => 'Salah mencatat nominal.'])->assertSessionHasNoErrors();
    $voided = $final->fresh();
    expect($voided->status)->toBe('void')->and($voided->number)->toBe($final->number)->and($voided->void_reason)->toBe('Pembayaran dibatalkan: Salah mencatat nominal.')
        ->and($voided->voided_by)->toBe($this->s->owner->id)->and($voided->voided_at)->not->toBeNull()
        ->and(kwpIssues([$final->id], 'issued'))->toBe(1)->and(kwpIssues([$final->id], 'voided'))->toBe(1)
        ->and(Document::query()->whereKey($draft->id)->exists())->toBeTrue();

    $this->post("/payments/{$open->id}/void", ['reason' => 'Dicatat dua kali oleh petugas.'])->assertSessionHasNoErrors();
    expect(Document::query()->whereKey($draft->id)->exists())->toBeFalse()->and(Document::query()->where('type', 'KWP')->count())->toBe(1)
        ->and(ActivityLog::query()->where('action', 'A-DOC-11')->where('subject_id', $final->id)->sole()->reason)->toBe('Pembayaran dibatalkan: Salah mencatat nominal.');

    // The voided receipt stays in the stage beside its voided payment and in the list; the voided payment gets no new one.
    $this->get("/projects/{$this->s->project->id}/billing")->assertInertia(fn ($page) => $page
        ->where('billing.invoices.0.payments.0.status', 'void')
        ->where('billing.invoices.0.payments.0.receipt.status', 'void')->where('billing.invoices.0.payments.0.receipt.number', $final->number)
        ->where('billing.invoices.0.payments.0.availability.A-PAY-04.visible', false)
        ->where('billing.invoices.0.payments.1.receipt', null)->where('billing.invoices.0.payments.1.availability.A-PAY-04.visible', false));
    $this->get('/documents?type=KWP&status=void')->assertInertia(fn ($page) => $page->where('documents.data.0.number', $final->number)->where('documents.data.0.status', 'void'));
    kwpCreate($paid)->assertSessionHasErrors(['payment' => 'Pembayaran ini sudah dibatalkan.']);
    kwpCreate($open)->assertSessionHasErrors('payment');
    expect(Document::query()->where('type', 'KWP')->count())->toBe(1);
})->group('T-KWP-02', 'T-PAY-02');

test('the open revision of a receipt goes with its voided payment, and a revised receipt is voided in its current version', function () {
    $payment = kwpPay(['cash_amount' => 6_000_000]);
    $final = kwpFinal($payment);
    $this->post("/documents/{$final->id}/revise", ['reason' => 'Nama pembayar disesuaikan.', 'client_uuid' => (string) Str::uuid()])->assertSessionHasNoErrors();
    $revision = Document::query()->where('lineage_id', $final->lineage_id)->where('status', 'draft')->sole();

    $this->post("/payments/{$payment->id}/void", ['reason' => 'Salah mencatat nominal.'])->assertSessionHasNoErrors();
    expect(Document::query()->whereKey($revision->id)->exists())->toBeFalse()->and($final->fresh()->status)->toBe('void')
        ->and(Document::query()->where('lineage_id', $final->lineage_id)->count())->toBe(1);
})->group('T-KWP-02');

test('a new payment after a void gets the next receipt number; a voided number is never reused', function () {
    $wrong = kwpPay(['cash_amount' => 6_000_000]);
    $old = kwpFinal($wrong);
    $this->post("/payments/{$wrong->id}/void", ['reason' => 'Salah mencatat nominal.'])->assertSessionHasNoErrors();

    $right = kwpPay(['cash_amount' => 6_000_000]);
    $new = kwpFinal($right);
    expect($new->number)->not->toBe($old->number)->and($new->sequence)->toBeGreaterThan($old->sequence)
        ->and(Document::query()->where('number', $old->number)->count())->toBe(1)
        ->and(Document::query()->where('number', $old->number)->sole()->status)->toBe('void')
        ->and(DB::table('document_issues')->where('number', $old->number)->pluck('event')->sort()->values()->all())->toBe(['issued', 'voided']);
})->group('T-KWP-02', 'T-NUM-02');

test('voiding a payment never touches the invoice documents or another payment receipt', function () {
    $kept = kwpPay(['cash_amount' => 6_000_000]);
    $dropped = kwpPay(['cash_amount' => 1_000_000]);
    $keptFinal = kwpFinal($kept);
    kwpFinal($dropped);
    $invoiceDocument = BillingActions::document($this->invoice, 'INV');

    $this->post("/payments/{$dropped->id}/void", ['reason' => 'Dicatat dua kali oleh petugas.'])->assertSessionHasNoErrors();
    expect($keptFinal->fresh()->status)->toBe('final')->and($invoiceDocument->fresh()->status)->toBe('final')->and($this->invoice->fresh()->status)->toBe('final');
})->group('T-KWP-02');

// ─── T-KWP-03 the invoice-level Kuitansi never doubles the value ──────────────────────────────────────────────────────

test('a Kuitansi prints Untuk proses pembayaran once its invoice has a final receipt, even when the invoice is Lunas', function () {
    $first = kwpPay(['cash_amount' => 12_000_000]);
    kwpPay(['cash_amount' => 10_400_000]);
    expect(DB::table('invoice_balances')->where('invoice_id', $this->invoice->id)->value('payment_status'))->toBe('paid');
    kwpFinal($first);

    $kw = kwpKuitansi($this->invoice);
    $this->get("/documents/{$kw->id}")->assertInertia(fn ($page) => $page->where('readiness.warnings.0.key', 'receipts'));
    BillingActions::finalizeDocument($kw)->assertOk();
    expect($kw->fresh()->snapshot['options']['pre_payment'])->toBeTrue()->and(kwpPdf($kw))->toContain('Untuk proses pembayaran')->toContain('Rp 22.400.000');
})->group('T-KWP-03', 'T-DOC-06');

test('a draft or a voided receipt does not change the Kuitansi: only a final, non-void one does', function () {
    $payment = kwpPay(['cash_amount' => 22_400_000]);
    kwpCreate($payment)->assertSessionHasNoErrors();
    $kw = kwpKuitansi($this->invoice);
    // Only a draft receipt exists: the Kuitansi of a Lunas invoice still reads as settled.
    $this->get("/documents/{$kw->id}")->assertInertia(fn ($page) => $page->where('readiness.warnings', []));
    Document::query()->where('type', 'KWP')->delete();
    $final = kwpFinal($payment);
    $this->post("/documents/{$final->id}/void", ['reason' => 'Dibuat atas pembayaran yang keliru dipilih.'])->assertSessionHasNoErrors();
    $this->get("/documents/{$kw->id}")->assertInertia(fn ($page) => $page->where('readiness.warnings', []));
    BillingActions::finalizeDocument($kw)->assertOk();
    expect($kw->fresh()->snapshot['options']['pre_payment'])->toBeFalse();
})->group('T-KWP-03');

test('a receipt is refused while the invoice has a final Kuitansi printed as settled, and allowed again once that Kuitansi is voided', function () {
    $payment = kwpPay(['cash_amount' => 22_400_000]);
    $kw = kwpKuitansi($this->invoice);
    BillingActions::finalizeDocument($kw)->assertOk();
    expect($kw->fresh()->snapshot['options']['pre_payment'])->toBeFalse();

    kwpCreate($payment)->assertSessionHasErrors('payment');
    expect(session('errors')->first('payment'))->toContain($kw->fresh()->number)->toContain('tanda lunas')->toContain('Batalkan Kuitansi itu')
        ->and(Document::query()->where('type', 'KWP')->count())->toBe(0);

    $this->post("/documents/{$kw->id}/void", ['reason' => 'Diganti kuitansi per pembayaran.'])->assertSessionHasNoErrors();
    kwpCreate($payment)->assertSessionHasNoErrors();
    expect(Document::query()->where('type', 'KWP')->count())->toBe(1);
})->group('T-KWP-03');

test('a receipt draft made before such a Kuitansi was finalized cannot be finalized until that Kuitansi is voided', function () {
    $payment = kwpPay(['cash_amount' => 22_400_000]);
    kwpCreate($payment)->assertSessionHasNoErrors();
    $receipt = kwpOf($payment);
    $kw = kwpKuitansi($this->invoice);
    BillingActions::finalizeDocument($kw)->assertOk();

    BillingActions::finalizeDocument($receipt)->assertStatus(422)->assertJsonValidationErrors('document');
    expect($receipt->fresh()->status)->toBe('draft')->and($receipt->fresh()->number)->toBeNull();
    $this->post("/documents/{$kw->id}/void", ['reason' => 'Diganti kuitansi per pembayaran.'])->assertSessionHasNoErrors();
    BillingActions::finalizeDocument($receipt)->assertOk();
    expect($receipt->fresh()->status)->toBe('final');
})->group('T-KWP-03');

test('a Kuitansi that is not for the whole invoice is unaffected: a partly paid invoice still prints Untuk proses pembayaran', function () {
    $payment = kwpPay(['cash_amount' => 6_000_000]);
    $kw = kwpKuitansi($this->invoice);
    BillingActions::finalizeDocument($kw)->assertOk();
    expect($kw->fresh()->snapshot['options']['pre_payment'])->toBeTrue();
    // A pre-payment Kuitansi may stand beside receipts.
    kwpCreate($payment)->assertSessionHasNoErrors();
    expect(Document::query()->where('type', 'KWP')->count())->toBe(1);
})->group('T-KWP-03');

// ─── T-KWP-05 scope and permission ───────────────────────────────────────────────────────────────────────────────────

test('a receipt of another company is 404 for every route that reaches it and nothing is created', function () {
    $payment = kwpPay(['cash_amount' => 6_000_000]);
    $final = kwpFinal($payment);
    $other = kwpPay(['cash_amount' => 1_000_000]);

    $stranger = User::factory()->admin(Company::factory()->create())->create();
    $this->actingAs($stranger);
    kwpCreate($other)->assertNotFound();
    $this->get("/documents/{$final->id}")->assertNotFound();
    $this->get("/documents/{$final->id}/download")->assertNotFound();
    $this->post("/documents/{$final->id}/void", ['reason' => 'Mencoba membatalkan milik lain.'])->assertNotFound();
    $this->get('/documents?type=KWP')->assertInertia(fn ($page) => $page->where('documents.data', []));
    expect(Document::query()->where('type', 'KWP')->count())->toBe(1);
})->group('T-KWP-05', 'T-SEC-02');

test('an admin of the company, who holds billing.manage, makes receipts and finalizes them', function () {
    $payment = kwpPay(['cash_amount' => 6_000_000]);
    $this->actingAs(User::factory()->admin($this->s->company)->create());
    kwpCreate($payment)->assertSessionHasNoErrors();
    BillingActions::finalizeDocument(kwpOf($payment))->assertOk();
    expect(Document::query()->where('type', 'KWP')->where('status', 'final')->count())->toBe(1);
})->group('T-KWP-05');
