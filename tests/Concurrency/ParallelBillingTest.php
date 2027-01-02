<?php

use App\Domain\Billing\InvoiceBalances;
use App\Domain\Billing\InvoiceBilling;
use App\Domain\Billing\InvoiceDocuments;
use App\Domain\Billing\InvoiceWriter;
use App\Domain\Billing\Payments;
use App\Domain\Documents\DocumentDrafts;
use App\Domain\Documents\DocumentProfiles;
use App\Domain\Documents\FinalizeDocument;
use App\Http\Controllers\InvoiceTaxNumberController;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\BillingActions;
use Tests\Support\DeliveryScenario;
use Tests\Support\ParallelRunner;

/*
 * Parallel requests against the project and invoice row locks (docs/02 §9, BR-61, BR-70–BR-74): the project value is never
 * invoiced twice, a repeated key makes one invoice or one payment, the remainder is settled once, and a payment never lands
 * on an invoice that is being voided. The data is committed (separate processes must see it), so the schema is rebuilt before
 * and after each test.
 */

beforeEach(function () {
    Artisan::call('migrate:fresh', ['--force' => true]);
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make();
    BillingActions::prepare($this->s, 'exclusive');
});

afterEach(function () {
    Artisan::call('migrate:fresh', ['--force' => true]);
});

/** @param  array<string, mixed>  $data */
function parInvoice(DeliveryScenario $s, array $data = [], ?string $uuid = null): Closure
{
    return fn () => InvoiceWriter::create($s->project->fresh(), ['kind' => 'termin', 'layout' => 'invoice', 'bank_account_id' => null, 'termin_percent' => '60',
        'termin_amount' => null, 'delivery_ids' => [], 'client_uuid' => $uuid ?? (string) Str::uuid(), ...$data], $s->owner)[0]->id;
}

/** A final invoice of the scenario (committed), by the given termin percent. */
function finalInvoice(DeliveryScenario $s, string $percent = '100'): Invoice
{
    [$invoice] = InvoiceWriter::create($s->project->fresh(), ['kind' => 'termin', 'layout' => 'invoice', 'bank_account_id' => null, 'termin_percent' => $percent,
        'termin_amount' => null, 'delivery_ids' => [], 'client_uuid' => (string) Str::uuid()], $s->owner);
    $document = InvoiceDocuments::invoiceDocument($invoice);
    app(FinalizeDocument::class)->run($document, $document->version, (string) Str::uuid(), $s->owner);
    InvoiceBilling::mark($invoice->fresh(), '2026-06-10', null, $s->owner);

    return $invoice->fresh();
}

/** @return array<string, mixed> */
function payData(int $cash, ?string $uuid = null, array $overrides = []): array
{
    return ['client_uuid' => $uuid ?? (string) Str::uuid(), 'received_date' => '2026-06-10', 'cash_amount' => $cash, 'method' => 'tunai', 'bank_account_id' => null,
        'reference' => null, 'overpayment_confirmed' => false, 'deductions' => [], ...$overrides];
}

test('two parallel termin invoices for the same project value: exactly one is created and the other is told the remainder (BR-61)', function () {
    $outcome = ParallelRunner::run(['a' => parInvoice($this->s), 'b' => parInvoice($this->s)]);
    $ok = array_values(array_filter($outcome, fn ($o) => $o['ok']));
    $refused = array_values(array_filter($outcome, fn ($o) => ! $o['ok']));

    expect($ok)->toHaveCount(1)->and($refused)->toHaveCount(1)
        ->and($refused[0]['errors']['termin_percent'][0])->toBe('Melebihi nilai proyek yang belum ditagih (sisa Rp8.960.000).')
        ->and(Invoice::query()->count())->toBe(1)->and((int) Invoice::query()->sum('total'))->toBe(13_440_000);
})->group('T-INV-01');

test('four parallel termin invoices of 30 percent: three fit the project value and one is refused', function () {
    $jobs = [];
    foreach (['a', 'b', 'c', 'd'] as $name) {
        $jobs[$name] = parInvoice($this->s, ['termin_percent' => '30']);
    }
    $outcome = ParallelRunner::run($jobs);
    expect(count(array_filter($outcome, fn ($o) => $o['ok'])))->toBe(3)
        ->and(Invoice::query()->count())->toBe(3)->and((int) Invoice::query()->sum('total'))->toBeLessThanOrEqual(22_400_000)
        ->and(Invoice::query()->pluck('termin_no')->sort()->values()->all())->toBe([1, 2, 3]);
})->group('T-INV-01');

test('parallel requests with the same client_uuid make one invoice and every request gets it', function () {
    $uuid = (string) Str::uuid();
    $outcome = ParallelRunner::run(['a' => parInvoice($this->s, [], $uuid), 'b' => parInvoice($this->s, [], $uuid), 'c' => parInvoice($this->s, [], $uuid)]);
    expect(array_column($outcome, 'ok'))->toBe([true, true, true])->and(array_unique(array_column($outcome, 'result')))->toHaveCount(1)
        ->and(Invoice::query()->where('client_uuid', $uuid)->count())->toBe(1)->and(Invoice::query()->count())->toBe(1);
})->group('T-INV-01');

test('parallel payments with the same client_uuid make one payment (T-PAY-02)', function () {
    $invoice = finalInvoice($this->s);
    $uuid = (string) Str::uuid();
    $pay = fn () => Payments::record($invoice, payData(3_000_000, $uuid), null, $this->s->owner)[0]->id;
    $outcome = ParallelRunner::run(['a' => $pay, 'b' => $pay, 'c' => $pay]);
    expect(array_column($outcome, 'ok'))->toBe([true, true, true])->and(array_unique(array_column($outcome, 'result')))->toHaveCount(1)
        ->and(Payment::query()->where('client_uuid', $uuid)->count())->toBe(1)->and((int) InvoiceBalances::row($invoice->id)->settled)->toBe(3_000_000);
})->group('T-PAY-02');

test('two parallel payments of the whole remainder: one settles it, the other must confirm an overpayment and is refused without', function () {
    $invoice = finalInvoice($this->s);
    $pay = fn () => Payments::record($invoice, payData(22_400_000), null, $this->s->owner)[0]->id;
    $outcome = ParallelRunner::run(['a' => $pay, 'b' => $pay]);
    $ok = array_values(array_filter($outcome, fn ($o) => $o['ok']));
    $refused = array_values(array_filter($outcome, fn ($o) => ! $o['ok']));
    expect($ok)->toHaveCount(1)->and($refused)->toHaveCount(1)->and($refused[0]['errors'])->toHaveKey('overpayment_confirmed')
        ->and(Payment::query()->count())->toBe(1)->and(InvoiceBalances::row($invoice->id)->payment_status)->toBe('paid')
        ->and((int) InvoiceBalances::row($invoice->id)->remaining)->toBe(0);
})->group('T-PAY-01');

test('a write-off and a payment of the remainder in parallel never settle more than the invoice (BR-72)', function () {
    $invoice = finalInvoice($this->s);
    $writeOff = fn () => Payments::writeOff($invoice, (string) Str::uuid(), null, 'Klien tidak dapat dihubungi lagi.', null, $this->s->owner)[0]->id;
    $pay = fn () => Payments::record($invoice, payData(22_400_000), null, $this->s->owner)[0]->id;
    $outcome = ParallelRunner::run(['w' => $writeOff, 'p' => $pay]);
    expect(count(array_filter($outcome, fn ($o) => $o['ok'])))->toBe(1)
        ->and((int) InvoiceBalances::row($invoice->id)->settled)->toBe(22_400_000)->and((int) InvoiceBalances::row($invoice->id)->remaining)->toBe(0)
        ->and(Payment::query()->count())->toBe(1);
})->group('T-PAY-01');

test('a payment and the removal of the billing mark in parallel: a payment always leaves the invoice billed (BR-63)', function () {
    $invoice = finalInvoice($this->s);
    $pay = fn () => Payments::record($invoice, payData(1_000_000), null, $this->s->owner)[0]->id;
    $unmark = fn () => InvoiceBilling::unmark($invoice, $this->s->owner)->id;
    ParallelRunner::run(['p' => $pay, 'u' => $unmark]);
    $after = $invoice->fresh();
    expect(Payment::query()->where('status', 'active')->count())->toBe(1)->and($after->billed_date)->not->toBeNull();
})->group('T-INV-02');

test('a payment and the voiding of its Invoice in parallel: an invoice is never voided while a payment is active (BR-65)', function () {
    $invoice = finalInvoice($this->s);
    $document = InvoiceDocuments::invoiceDocument($invoice);
    $pay = fn () => Payments::record($invoice, payData(1_000_000), null, $this->s->owner)[0]->id;
    $void = fn () => DocumentDrafts::void($document, 'Invoice dibatalkan karena salah.', $this->s->owner)->id;
    ParallelRunner::run(['p' => $pay, 'v' => $void]);
    $active = Payment::query()->where('status', 'active')->count();
    $status = $invoice->fresh()->status;
    expect($active === 0 || $status === 'final')->toBeTrue()
        ->and($status === 'void' ? $active : 0)->toBe(0);
})->group('T-DOC-05');

test('two parallel requests saving the same NSFP on different invoices let one succeed and reject the other with a validation error (JOGJA-F17-007)', function () {
    $first = finalInvoice($this->s, '50');
    $second = finalInvoice($this->s, '50');
    $save = function (Invoice $target): bool {
        $request = Request::create("/invoices/{$target->id}/tax-invoice", 'POST', ['tax_invoice_number' => '0100002612345678']);
        $request->setUserResolver(fn () => $this->s->owner);
        app(InvoiceTaxNumberController::class)($request, $target);

        return true;
    };

    $outcome = ParallelRunner::run([
        'a' => fn () => $save($first),
        'b' => fn () => $save($second),
    ]);
    $ok = array_values(array_filter($outcome, fn ($o) => $o['ok']));
    $refused = array_values(array_filter($outcome, fn ($o) => ! $o['ok']));

    expect($ok)->toHaveCount(1)->and($refused)->toHaveCount(1)
        ->and($refused[0]['errors']['tax_invoice_number'][0] ?? null)->toBe('Nomor faktur pajak ini sudah dipakai tagihan lain perusahaan ini.')
        ->and(Invoice::query()->where('tax_invoice_number', '0100002612345678')->count())->toBe(1);
})->group('T-INV-04');

test('T-V3-SERIES two projects issuing concurrently receive distinct company ordinals and register entries', function () {
    $s = $this->s;
    DocumentProfiles::publish($s->company, $s->owner, [
        'type' => 'PNW', 'purpose' => 'series', 'version' => 0,
        'settings' => ['format' => '{usaha}/{jenis}/{tahun}/{urut}', 'digits' => 4, 'first' => 19, 'cycle' => 'year'],
    ]);
    $second = Project::factory()->for($s->company)->for($s->project->client)->withItems([['Kertas', '2', 35000]])->create();
    $jobs = [];
    foreach ([$s->project, $second] as $project) {
        [$document] = DocumentDrafts::create($project, 'PNW', (string) Str::uuid(), $s->owner);
        $draft = $document->fresh();
        $jobs['project-'.$project->id] = fn () => app(FinalizeDocument::class)->run($draft, $draft->version, (string) Str::uuid(), $s->owner)->number;
    }
    $outcomes = ParallelRunner::run($jobs);
    expect(array_column($outcomes, 'ok'))->toBe([true, true]);
    $numbers = array_column($outcomes, 'result');
    sort($numbers);
    expect($numbers)->toBe(['C001/PNW/2026/0019', 'C001/PNW/2026/0020'])
        ->and(DB::table('document_issues')->where('event', 'issued')->whereIn('number', $numbers)->distinct()->count('sequence'))->toBe(2);
})->group('T-NUM-01');
