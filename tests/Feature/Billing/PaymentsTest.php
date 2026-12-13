<?php

use App\Domain\Billing\InvoiceBalances;
use App\Models\ActivityLog;
use App\Models\Attachment;
use App\Models\CompanyBankAccount;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\BillingActions;
use Tests\Support\DeliveryScenario;

/*
 * T-PAY-01 recording payments with deductions, derived statuses and the owner's write-off; T-PAY-02 voiding and idempotency
 * (S11, BR-70–BR-75). The parallel cases are in tests/Concurrency/ParallelBillingTest.php.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make();
    $this->bank = BillingActions::prepare($this->s, 'exclusive');
    $this->actingAs($this->s->owner);
    // A final invoice worth Rp 22.400.000 (Rp 20.000.000 plus PPN 12%), not yet billed.
    $this->invoice = BillingActions::final();
});

/** The project grows by one more item, so a further invoice fits beside the Penuh one of the scenario. */
function morePlan(): void
{
    DeliveryScenario::item(test()->s->project, 4, 'Jasa tambahan', '1', 'service', null);
}

function invoiceBalance(Invoice $invoice): object
{
    return InvoiceBalances::row($invoice->id);
}

// ─── T-PAY-01 ────────────────────────────────────────────────────────────────────────────────────────────────────────

test('Catat pembayaran records a partial payment: Dibayar sebagian, and an unbilled invoice becomes billed on the payment date', function () {
    expect($this->invoice->billed_date)->toBeNull();
    BillingActions::pay($this->invoice, ['cash_amount' => 5_000_000, 'received_date' => '2026-06-08', 'method' => 'tunai', 'reference' => 'Kwitansi 17'])
        ->assertSessionHasNoErrors()->assertRedirect("/projects/{$this->s->project->id}/billing");

    $payment = BillingActions::lastPayment();
    $row = invoiceBalance($this->invoice);
    expect($payment->cash_amount)->toBe(5_000_000)->and($payment->status)->toBe('active')->and($payment->company_id)->toBe($this->s->company->id)
        ->and($payment->project_id)->toBe($this->s->project->id)->and($payment->reference)->toBe('Kwitansi 17')
        ->and($row->payment_status)->toBe('partial')->and((int) $row->settled)->toBe(5_000_000)->and((int) $row->remaining)->toBe(17_400_000)
        ->and($this->invoice->fresh()->billed_date->toDateString())->toBe('2026-06-08')
        ->and($this->invoice->fresh()->due_date)->not->toBeNull()
        ->and(ActivityLog::query()->where('action', 'A-PAY-01')->count())->toBe(1);
    // The flash is the contract success text with the derived status.
    expect(json_encode(session('inertia.flash_data')))->toContain('Pembayaran dicatat. Status: Dibayar sebagian.');
})->group('T-PAY-01');

test('cash plus deductions settle the invoice: Lunas, with cash and deductions kept apart (BR-72)', function () {
    BillingActions::mark($this->invoice)->assertSessionHasNoErrors();
    BillingActions::pay($this->invoice, [
        'cash_amount' => 20_000_000, 'method' => 'transfer', 'bank_account_id' => $this->bank->id,
        'deductions' => [['type' => 'pph_22', 'amount' => 1_500_000, 'reference' => 'BP-001'], ['type' => 'ppn_dipungut', 'amount' => 900_000]],
    ])->assertSessionHasNoErrors();

    $row = invoiceBalance($this->invoice);
    expect((int) $row->cash_in)->toBe(20_000_000)->and((int) $row->deductions)->toBe(2_400_000)->and((int) $row->write_off)->toBe(0)
        ->and((int) $row->settled)->toBe(22_400_000)->and((int) $row->remaining)->toBe(0)->and($row->payment_status)->toBe('paid')
        ->and(DB::table('payment_deductions')->where('payment_id', BillingActions::lastPayment()->id)->count())->toBe(2);
    expect(json_encode(session('inertia.flash_data')))->toContain('Status: Lunas.');

    // The billing stage shows the same split.
    $this->get("/projects/{$this->s->project->id}/billing")->assertInertia(fn ($page) => $page->where('billing.invoices.0.payment_label', 'Lunas')
        ->where('billing.invoices.0.cash_in', 20_000_000)->where('billing.invoices.0.deductions', 2_400_000)->where('billing.invoices.0.remaining', 0)
        ->where('billing.summary.cash_in', 20_000_000)->where('billing.summary.receivable', 0));
})->group('T-PAY-01');

test('BR-70 the settled amount is above 0, the date is not in the future and a transfer names a bank account of the invoice company', function () {
    BillingActions::pay($this->invoice, ['cash_amount' => 0])->assertSessionHasErrors(['cash_amount' => 'Isi jumlah uang diterima atau potongan.']);
    BillingActions::pay($this->invoice, ['received_date' => '2026-06-11'])->assertSessionHasErrors('received_date');
    BillingActions::pay($this->invoice, ['method' => 'transfer'])->assertSessionHasErrors('bank_account_id');
    BillingActions::pay($this->invoice, ['cash_amount' => -5])->assertSessionHasErrors('cash_amount');
    BillingActions::pay($this->invoice, ['method' => 'emas'])->assertSessionHasErrors('method');
    BillingActions::pay($this->invoice, ['deductions' => [['type' => 'pph_22', 'amount' => 0]]])->assertSessionHasErrors('deductions.0.amount');
    BillingActions::pay($this->invoice, ['deductions' => [['type' => 'pajak_ajaib', 'amount' => 5]]])->assertSessionHasErrors('deductions.0.type');

    $other = DeliveryScenario::make('C002');
    $foreign = new CompanyBankAccount(['bank_name' => 'Bank Lain', 'account_number' => '9876543210', 'account_holder' => 'PT Lain', 'is_default' => true, 'is_active' => true]);
    $foreign->company_id = $other->company->id;
    $foreign->save();
    BillingActions::pay($this->invoice, ['method' => 'transfer', 'bank_account_id' => $foreign->id])->assertSessionHasErrors('bank_account_id');
    BillingActions::pay($this->invoice, ['method' => 'transfer', 'bank_account_id' => 999999])->assertSessionHasErrors('bank_account_id');
    expect(Payment::query()->count())->toBe(0);
})->group('T-PAY-01');

test('settling a deduction only is a payment: a settled amount above 0 is what counts, cash may be 0', function () {
    BillingActions::pay($this->invoice, ['cash_amount' => 0, 'deductions' => [['type' => 'biaya_bank', 'amount' => 6_500]]])->assertSessionHasNoErrors();
    expect((int) invoiceBalance($this->invoice)->settled)->toBe(6_500)->and((int) invoiceBalance($this->invoice)->cash_in)->toBe(0);
})->group('T-PAY-01');

test('a payment above the remaining amount needs the overpayment confirmation and then is Lebih bayar', function () {
    BillingActions::pay($this->invoice, ['cash_amount' => 22_400_001])
        ->assertSessionHasErrors(['overpayment_confirmed' => 'Pembayaran melebihi sisa tagihan. Konfirmasi dahulu untuk mencatatnya sebagai lebih bayar.']);
    expect(Payment::query()->count())->toBe(0);

    BillingActions::pay($this->invoice, ['cash_amount' => 22_500_000, 'overpayment_confirmed' => true])->assertSessionHasNoErrors();
    $row = invoiceBalance($this->invoice);
    expect(BillingActions::lastPayment()->overpayment_confirmed)->toBeTrue()->and($row->payment_status)->toBe('overpaid')->and((int) $row->remaining)->toBe(-100_000);
    $this->get("/projects/{$this->s->project->id}/billing")->assertInertia(fn ($page) => $page->where('billing.invoices.0.payment_label', 'Lebih bayar'));
})->group('T-PAY-01');

test('a payment is recorded only on a final invoice that is not void', function () {
    morePlan();
    $draft = BillingActions::draft(['kind' => 'termin', 'termin_amount' => 100_000]);
    BillingActions::pay($draft)->assertSessionHasErrors('invoice');

    $voidable = BillingActions::final(['kind' => 'termin', 'termin_amount' => 200_000]);
    $doc = BillingActions::document($voidable, 'INV');
    $this->post("/documents/{$doc->id}/void", ['reason' => 'Dibatalkan sebelum dibayar.'])->assertSessionHasNoErrors();
    BillingActions::pay($voidable)->assertSessionHasErrors('invoice');
    expect(Payment::query()->count())->toBe(0);
})->group('T-PAY-01');

test('the proof of a payment is stored as a project attachment and stays after the payment is voided', function () {
    BillingActions::pay($this->invoice, ['proof' => UploadedFile::fake()->createWithContent('bukti.pdf', "%PDF-1.4\n1 0 obj << >> endobj\ntrailer << >>\n%%EOF\n"), 'cash_amount' => 3_000_000])->assertSessionHasNoErrors();
    $payment = BillingActions::lastPayment();
    $attachment = Attachment::query()->findOrFail($payment->proof_attachment_id);
    expect($attachment->project_id)->toBe($this->s->project->id)->and($attachment->kind)->toBe('bukti_transfer')
        ->and($attachment->proofOf())->toBe('pembayaran');

    $this->post("/payments/{$payment->id}/void", ['reason' => 'Nominal salah ketik.'])->assertSessionHasNoErrors();
    expect(Attachment::query()->find($attachment->id))->not->toBeNull()->and(Payment::query()->find($payment->id)->proof_attachment_id)->toBe($attachment->id);
    $this->delete("/attachments/{$attachment->id}")->assertSessionHasErrors();
    expect(Attachment::query()->find($attachment->id))->not->toBeNull();

    BillingActions::pay($this->invoice, ['proof' => UploadedFile::fake()->create('program.exe', 5, 'application/x-msdownload')])->assertSessionHasErrors(['proof' => 'Bukti pembayaran harus berupa file PDF atau gambar.']);
})->group('T-PAY-01');

test('BR-75 recording or voiding money is the only way money moves: finalizing a Kuitansi records no payment', function () {
    BillingActions::mark($this->invoice)->assertSessionHasNoErrors();
    $this->post("/projects/{$this->s->project->id}/documents", ['type' => 'KW', 'source_type' => 'invoice', 'source_id' => $this->invoice->id, 'client_uuid' => (string) Str::uuid()])->assertSessionHasNoErrors();
    $kw = Document::query()->where('type', 'KW')->sole();
    BillingActions::finalizeDocument($kw)->assertOk();
    expect(Payment::query()->count())->toBe(0)->and((int) invoiceBalance($this->invoice)->settled)->toBe(0)->and(invoiceBalance($this->invoice)->payment_status)->toBe('unpaid');
})->group('T-PAY-01');

// ─── write-off ───────────────────────────────────────────────────────────────────────────────────────────────────────

test('Hapuskan sisa piutang writes the exact remainder off as a loss, never as cash, and the invoice becomes Lunas', function () {
    BillingActions::mark($this->invoice)->assertSessionHasNoErrors();
    BillingActions::pay($this->invoice, ['cash_amount' => 20_000_000])->assertSessionHasNoErrors();
    $uuid = (string) Str::uuid();
    $this->post("/invoices/{$this->invoice->id}/write-off", ['client_uuid' => $uuid, 'expected' => 2_400_000, 'reason' => 'Klien tidak dapat dihubungi lagi.'])->assertSessionHasNoErrors();

    $row = invoiceBalance($this->invoice);
    $writeOff = Payment::query()->where('client_uuid', $uuid)->sole();
    $deduction = DB::table('payment_deductions')->where('payment_id', $writeOff->id)->sole();
    expect($writeOff->cash_amount)->toBe(0)->and($deduction->type)->toBe('penghapusan')->and((int) $deduction->amount)->toBe(2_400_000)
        ->and((int) $row->write_off)->toBe(2_400_000)->and((int) $row->cash_in)->toBe(20_000_000)->and((int) $row->deductions)->toBe(0)
        ->and($row->payment_status)->toBe('paid')->and((int) $row->remaining)->toBe(0)
        ->and(ActivityLog::query()->where('action', 'A-PAY-03')->count())->toBe(1);

    // Nothing is left to write off, and the same key returns the first result without a second write-off.
    $this->post("/invoices/{$this->invoice->id}/write-off", ['client_uuid' => $uuid, 'reason' => 'Klien tidak dapat dihubungi lagi.'])->assertSessionHasNoErrors();
    $this->post("/invoices/{$this->invoice->id}/write-off", ['client_uuid' => (string) Str::uuid(), 'reason' => 'Klien tidak dapat dihubungi lagi.'])
        ->assertSessionHasErrors(['invoice' => 'Tidak ada sisa piutang.']);
    expect(Payment::query()->where('cash_amount', 0)->count())->toBe(1);

    // It is voided like any payment (A-PAY-02) and the receivable comes back.
    $this->post("/payments/{$writeOff->id}/void", ['reason' => 'Klien ternyata akan membayar.'])->assertSessionHasNoErrors();
    expect((int) invoiceBalance($this->invoice)->remaining)->toBe(2_400_000)->and((int) invoiceBalance($this->invoice)->write_off)->toBe(0);
})->group('T-PAY-01');

test('the write-off is owner-only: hidden and refused with 403 for an admin, and never offered in the normal payment form', function () {
    BillingActions::mark($this->invoice)->assertSessionHasNoErrors();
    $admin = User::factory()->admin($this->s->company)->create();
    $this->actingAs($admin);

    $this->get("/projects/{$this->s->project->id}/billing")->assertOk()
        ->assertInertia(fn ($page) => $page->where('billing.invoices.0.availability.A-PAY-03.visible', false));
    $this->post("/invoices/{$this->invoice->id}/write-off", ['client_uuid' => (string) Str::uuid(), 'reason' => 'Klien tidak dapat dihubungi lagi.'])->assertForbidden();
    BillingActions::pay($this->invoice, ['cash_amount' => 0, 'deductions' => [['type' => 'penghapusan', 'amount' => 22_400_000]]])
        ->assertSessionHasErrors('deductions.0.type');
    expect(Payment::query()->count())->toBe(0);

    $this->actingAs($this->s->owner);
    $this->get("/projects/{$this->s->project->id}/billing")->assertInertia(fn ($page) => $page->where('billing.invoices.0.availability.A-PAY-03.enabled', true));
})->group('T-PAY-01');

test('JOGJA-NEW-02 only the owner voids a write-off: an admin with billing.manage gets 403 and does not see the action', function () {
    BillingActions::mark($this->invoice)->assertSessionHasNoErrors();
    BillingActions::pay($this->invoice, ['cash_amount' => 20_000_000])->assertSessionHasNoErrors();
    $cash = BillingActions::lastPayment();
    $this->post("/invoices/{$this->invoice->id}/write-off", ['client_uuid' => (string) Str::uuid(), 'expected' => 2_400_000, 'reason' => 'Klien tidak dapat dihubungi lagi.'])->assertSessionHasNoErrors();
    $writeOff = Payment::query()->where('cash_amount', 0)->sole();

    $admin = User::factory()->admin($this->s->company)->create();
    $this->actingAs($admin);
    $this->get("/projects/{$this->s->project->id}/billing")->assertOk()
        ->assertInertia(fn ($page) => $page->where('billing.invoices.0.payments.0.availability.A-PAY-02.enabled', true)
            ->where('billing.invoices.0.payments.1.availability.A-PAY-02.visible', false));
    $this->post("/payments/{$writeOff->id}/void", ['reason' => 'Klien ternyata akan membayar.'])->assertForbidden();
    expect($writeOff->fresh()->status)->toBe('active')->and((int) invoiceBalance($this->invoice)->write_off)->toBe(2_400_000)
        ->and(ActivityLog::query()->where('action', 'A-PAY-02')->count())->toBe(0);
    // A cash payment stays the admin's to void.
    $this->post("/payments/{$cash->id}/void", ['reason' => 'Salah mencatat nominal.'])->assertSessionHasNoErrors();

    $this->actingAs($this->s->owner);
    $this->get("/projects/{$this->s->project->id}/billing")
        ->assertInertia(fn ($page) => $page->where('billing.invoices.0.payments.1.availability.A-PAY-02.enabled', true));
    $this->post("/payments/{$writeOff->id}/void", ['reason' => 'Klien ternyata akan membayar.'])->assertSessionHasNoErrors();
    $log = ActivityLog::query()->where('action', 'A-PAY-02')->where('subject_id', $writeOff->id)->sole();
    expect($writeOff->fresh()->status)->toBe('void')->and((int) invoiceBalance($this->invoice)->write_off)->toBe(0)
        ->and($log->changes['write_off'])->toBe([2_400_000, null]);
})->group('T-PAY-02');

test('the write-off needs a billed invoice, a reason of 10 to 500 characters and the remainder the owner saw', function () {
    $write = fn (array $data) => $this->post("/invoices/{$this->invoice->id}/write-off", ['client_uuid' => (string) Str::uuid(), 'reason' => 'Klien tidak dapat dihubungi lagi.', ...$data]);
    $write([])->assertSessionHasErrors(['invoice' => 'Tandai invoice sudah ditagihkan terlebih dahulu.']);
    BillingActions::mark($this->invoice)->assertSessionHasNoErrors();
    $write(['reason' => 'pendek'])->assertSessionHasErrors('reason');
    $write(['reason' => str_repeat('a', 501)])->assertSessionHasErrors('reason');
    $write(['expected' => 1_000])->assertSessionHasErrors(['expected' => 'Sisa piutang berubah. Periksa jumlah yang tampil, lalu coba lagi.']);
    $write(['received_date' => '2026-06-11'])->assertSessionHasErrors('received_date');
    expect(Payment::query()->count())->toBe(0);
    $write(['expected' => 22_400_000])->assertSessionHasNoErrors();
    expect((int) invoiceBalance($this->invoice)->write_off)->toBe(22_400_000)->and((int) invoiceBalance($this->invoice)->cash_in)->toBe(0);
})->group('T-PAY-01');

// ─── T-PAY-02 ────────────────────────────────────────────────────────────────────────────────────────────────────────

test('Batalkan pembayaran voids the payment with its reason, recomputes the status and keeps the record and its deductions', function () {
    BillingActions::pay($this->invoice, ['cash_amount' => 20_000_000, 'deductions' => [['type' => 'pph_22', 'amount' => 2_400_000]]])->assertSessionHasNoErrors();
    $payment = BillingActions::lastPayment();
    expect(invoiceBalance($this->invoice)->payment_status)->toBe('paid');

    $this->post("/payments/{$payment->id}/void", ['reason' => 'pendek'])->assertSessionHasErrors('reason');
    $this->post("/payments/{$payment->id}/void", ['reason' => 'Salah mencatat nominal.'])->assertSessionHasNoErrors();
    $voided = $payment->fresh();
    expect($voided->status)->toBe('void')->and($voided->void_reason)->toBe('Salah mencatat nominal.')->and($voided->voided_by)->toBe($this->s->owner->id)
        ->and($voided->voided_at)->not->toBeNull()->and($voided->cash_amount)->toBe(20_000_000)
        ->and(DB::table('payment_deductions')->where('payment_id', $payment->id)->count())->toBe(1)
        ->and(invoiceBalance($this->invoice)->payment_status)->toBe('unpaid')->and((int) invoiceBalance($this->invoice)->settled)->toBe(0)
        ->and(ActivityLog::query()->where('action', 'A-PAY-02')->count())->toBe(1);
    expect(json_encode(session('inertia.flash_data')))->toContain('Pembayaran dibatalkan. Status: Belum dibayar.');

    // A void payment cannot be voided again and has no edit route.
    $this->post("/payments/{$payment->id}/void", ['reason' => 'Dibatalkan sekali lagi.'])->assertSessionHasErrors('payment');
    foreach (['patch', 'put', 'delete'] as $verb) {
        expect(in_array($this->{$verb}("/payments/{$payment->id}", ['cash_amount' => 1])->getStatusCode(), [404, 405], true))->toBeTrue();
    }
    expect($payment->fresh()->cash_amount)->toBe(20_000_000);
})->group('T-PAY-02');

test('the database keeps payments as facts: no delete, no edit of the amounts, only active to void with a reason', function () {
    BillingActions::pay($this->invoice, ['cash_amount' => 3_000_000, 'deductions' => [['type' => 'biaya_bank', 'amount' => 6_500]]])->assertSessionHasNoErrors();
    $payment = BillingActions::lastPayment();
    $deduction = DB::table('payment_deductions')->where('payment_id', $payment->id)->sole();

    // Each statement runs in its own savepoint, so the refusal does not abort the surrounding test transaction.
    $refused = fn (Closure $statement) => expect(fn () => DB::transaction($statement))->toThrow(QueryException::class);
    $refused(fn () => DB::table('payments')->where('id', $payment->id)->delete());
    $refused(fn () => DB::table('payments')->where('id', $payment->id)->update(['cash_amount' => 1]));
    $refused(fn () => DB::table('payments')->where('id', $payment->id)->update(['status' => 'void'])); // no reason
    $refused(fn () => DB::table('payment_deductions')->where('id', $deduction->id)->update(['amount' => 1]));
    $refused(fn () => DB::table('payment_deductions')->where('id', $deduction->id)->delete());
    expect($payment->fresh()->cash_amount)->toBe(3_000_000);
})->group('T-PAY-02', 'T-SEC-04');

test('the same client_uuid returns the first payment and a different body is a 409 IDEMPOTENCY_MISMATCH', function () {
    $uuid = (string) Str::uuid();
    $body = ['client_uuid' => $uuid, 'received_date' => '2026-06-10', 'cash_amount' => 4_000_000, 'method' => 'tunai', 'deductions' => [['type' => 'pph_23', 'amount' => 80_000]]];
    $this->postJson("/invoices/{$this->invoice->id}/payments", $body)->assertRedirect();
    $this->postJson("/invoices/{$this->invoice->id}/payments", $body)->assertRedirect();
    expect(Payment::query()->count())->toBe(1)->and(DB::table('payment_deductions')->count())->toBe(1);

    $this->postJson("/invoices/{$this->invoice->id}/payments", [...$body, 'cash_amount' => 4_000_001])->assertStatus(409)->assertJsonPath('error.code', 'IDEMPOTENCY_MISMATCH');
    $this->postJson("/invoices/{$this->invoice->id}/payments", [...$body, 'deductions' => []])->assertStatus(409)->assertJsonPath('error.code', 'IDEMPOTENCY_MISMATCH');
    // The key belongs to this invoice only.
    morePlan();
    $other = BillingActions::final(['kind' => 'termin', 'termin_amount' => 100_000]);
    $this->postJson("/invoices/{$other->id}/payments", $body)->assertStatus(409)->assertJsonPath('error.code', 'IDEMPOTENCY_MISMATCH');
    expect(Payment::query()->count())->toBe(1);
})->group('T-PAY-02');

test('payments are limited to billing managers and to invoices of their companies; payments of other companies are 404', function () {
    $payment = (function () {
        BillingActions::pay($this->invoice)->assertSessionHasNoErrors();

        return BillingActions::lastPayment();
    })->call($this);

    $stranger = User::factory()->admin()->create();
    $this->actingAs($stranger);
    BillingActions::pay($this->invoice)->assertNotFound();
    $this->post("/payments/{$payment->id}/void", ['reason' => 'Mencoba membatalkan milik lain.'])->assertNotFound();
    $this->post("/invoices/{$this->invoice->id}/write-off", ['client_uuid' => (string) Str::uuid(), 'reason' => 'Mencoba menghapuskan piutang.'])->assertNotFound();
    expect($payment->fresh()->status)->toBe('active')->and(Payment::query()->count())->toBe(1);
})->group('T-PAY-02');
