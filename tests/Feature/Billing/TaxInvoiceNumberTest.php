<?php

use App\Domain\Documents\PackCompleteness;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BillingActions;
use Tests\Support\DeliveryScenario;

/*
 * T-INV-04 the NSFP of the Faktur Pajak made outside the app (JOGJA-GAP-007, BR-24): recorded per final invoice with PPN
 * through A-INV-07, digits only and unique per company among invoices that are not void, shown on S-26 and S-40 and required
 * by a document pack that asks for the Faktur pajak upload. A void invoice keeps its number and frees it for another invoice.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make();
});

function saveTaxNumber(Invoice $invoice, ?string $number, array $extra = [])
{
    return test()->post("/invoices/{$invoice->id}/tax-invoice", ['tax_invoice_number' => $number, ...$extra]);
}

test('a final invoice with PPN records its NSFP as digits, shown on the billing stage and the invoice list', function () {
    BillingActions::prepare($this->s, 'exclusive');
    $this->actingAs($this->s->owner);
    $invoice = BillingActions::final();

    $this->get("/projects/{$this->s->project->id}/billing")->assertInertia(fn ($page) => $page
        ->where('billing.invoices.0.needs_tax_invoice', true)->where('billing.invoices.0.tax_invoice_number', null)
        ->where('billing.invoices.0.availability.A-INV-07.visible', true));

    saveTaxNumber($invoice, '010.000-26.12345678')->assertSessionHasNoErrors()
        ->assertRedirect("/projects/{$this->s->project->id}/billing");
    expect($invoice->fresh()->tax_invoice_number)->toBe('0100002612345678');
    $log = DB::table('activity_log')->where('action', 'A-INV-07')->sole();
    expect(json_decode($log->changes, true))->toBe(['tax_invoice_number' => [null, '0100002612345678']]);

    $this->get('/invoices')->assertInertia(fn ($page) => $page
        ->where('invoices.data.0.tax_invoice_number', '0100002612345678')->where('invoices.data.0.needs_tax_invoice', true));

    // 17 digits (the Coretax format) are accepted as well; the list action returns to the list.
    saveTaxNumber($invoice, '04002600012345678', ['from_list' => true])->assertSessionHasNoErrors();
    expect($invoice->fresh()->tax_invoice_number)->toBe('04002600012345678');

    // Empty clears it.
    saveTaxNumber($invoice, '')->assertSessionHasNoErrors();
    expect($invoice->fresh()->tax_invoice_number)->toBeNull()->and(DB::table('activity_log')->where('action', 'A-INV-07')->count())->toBe(3);
})->group('T-INV-04');

test('the NSFP needs 16 or 17 digits and is unique per company among invoices that are not void', function () {
    BillingActions::prepare($this->s, 'exclusive');
    $this->actingAs($this->s->owner);
    $first = BillingActions::final(['kind' => 'termin', 'termin_percent' => '50']);
    $second = BillingActions::final(['kind' => 'termin', 'termin_percent' => '50']);

    foreach (['12345', '010.000-26.1234567A', '010000261234567890'] as $bad) {
        saveTaxNumber($first, $bad)->assertSessionHasErrors(['tax_invoice_number' => 'Nomor faktur pajak terdiri dari 16 atau 17 angka (titik dan tanda hubung boleh).']);
    }
    expect($first->fresh()->tax_invoice_number)->toBeNull();

    saveTaxNumber($first, '0100002612345678')->assertSessionHasNoErrors();
    saveTaxNumber($second, '010.000-26.12345678')->assertSessionHasErrors(['tax_invoice_number' => 'Nomor faktur pajak ini sudah dipakai tagihan lain perusahaan ini.']);
    expect($second->fresh()->tax_invoice_number)->toBeNull();

    // The database refuses a duplicate as well.
    expect(fn () => DB::transaction(fn () => DB::table('invoices')->where('id', $second->id)->update(['tax_invoice_number' => '0100002612345678'])))->toThrow(QueryException::class);

    // Voiding the first invoice keeps its number, frozen, and frees it for the other invoice.
    $this->post('/documents/'.BillingActions::document($first, 'INV')->id.'/void', ['reason' => 'Tagihan salah, diganti tagihan baru.'])->assertSessionHasNoErrors();
    expect($first->fresh()->status)->toBe('void')->and($first->fresh()->tax_invoice_number)->toBe('0100002612345678');
    expect(fn () => DB::transaction(fn () => DB::table('invoices')->where('id', $first->id)->update(['tax_invoice_number' => null])))->toThrow(QueryException::class);
    saveTaxNumber($first, '0100002612345679')->assertSessionHasErrors('tax_invoice_number');
    saveTaxNumber($second, '0100002612345678')->assertSessionHasNoErrors();
    expect($second->fresh()->tax_invoice_number)->toBe('0100002612345678');
})->group('T-INV-04');

test('a draft or an invoice without PPN has no Faktur Pajak, and an invoice of another company is not found', function () {
    BillingActions::prepare($this->s, 'none');
    $this->actingAs($this->s->owner);
    $draft = BillingActions::draft(['kind' => 'termin', 'termin_percent' => '40']);
    saveTaxNumber($draft, '0100002612345678')->assertSessionHasErrors(['tax_invoice_number' => 'Hanya tagihan final yang memuat PPN punya faktur pajak.']);

    $final = BillingActions::final(['kind' => 'termin', 'termin_percent' => '60']);
    expect($final->ppn)->toBe(0);
    saveTaxNumber($final, '0100002612345678')->assertSessionHasErrors('tax_invoice_number');
    $this->get("/projects/{$this->s->project->id}/billing")->assertInertia(fn ($page) => $page
        ->where('billing.invoices.1.needs_tax_invoice', false)->where('billing.invoices.1.availability.A-INV-07.visible', false));
    expect(Invoice::query()->whereNotNull('tax_invoice_number')->count())->toBe(0);

    // A user of another company does not see the invoice at all (out of scope = 404).
    $this->actingAs(User::factory()->admin(Company::factory()->create())->create());
    saveTaxNumber($final, '0100002612345678')->assertNotFound();
})->group('T-INV-04');

test('a pack that asks for the Faktur pajak upload lists every final invoice with PPN that has no NSFP yet', function () {
    BillingActions::prepare($this->s, 'exclusive');
    $this->actingAs($this->s->owner);
    $this->put("/projects/{$this->s->project->id}/document-pack", ['types' => ['INV'], 'uploads' => ['faktur_pajak'], 'remember' => false])
        ->assertSessionHasNoErrors();
    $invoice = BillingActions::final();
    $key = 'tax_invoice:'.$invoice->id;

    $missing = collect(PackCompleteness::missing($this->s->project->fresh()));
    expect($missing->firstWhere('key', $key)['label'] ?? null)->toBe('Nomor faktur pajak ('.$invoice->label().')');

    saveTaxNumber($invoice, '0100002612345678')->assertSessionHasNoErrors();
    expect(collect(PackCompleteness::missing($this->s->project->fresh()))->pluck('key')->all())->not->toContain($key);
})->group('T-INV-04');

test('a unique constraint race on NSFP returns HTTP 422 instead of HTTP 500', function () {
    BillingActions::prepare($this->s, 'exclusive');
    $this->actingAs($this->s->owner);
    $first = BillingActions::final(['kind' => 'termin', 'termin_percent' => '50']);
    $second = BillingActions::final(['kind' => 'termin', 'termin_percent' => '50']);

    // Simulate another transaction claiming the same NSFP after the exists() check passes but before $locked->save().
    $injected = false;
    Invoice::saving(function (Invoice $model) use ($first, $second, &$injected): void {
        if (! $injected && $model->id === $second->id && $model->tax_invoice_number === '0100002612345678') {
            $injected = true;
            DB::table('invoices')->where('id', $first->id)->update(['tax_invoice_number' => '0100002612345678']);
        }
    });

    $this->postJson("/invoices/{$second->id}/tax-invoice", ['tax_invoice_number' => '0100002612345678'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['tax_invoice_number' => 'Nomor faktur pajak ini sudah dipakai tagihan lain perusahaan ini.']);

    expect($second->fresh()->tax_invoice_number)->toBeNull();
})->group('T-INV-04');

test('T-V3-TAX binds the tax reference and its replacements to one invoice only', function () {
    BillingActions::prepare($this->s, 'exclusive');
    $this->actingAs($this->s->owner);
    $invoice = BillingActions::final(['kind' => 'termin', 'termin_percent' => '50']);
    $url = '/invoices/'.$invoice->id.'/tax-invoice';
    $payload = fn ($number) => [
        'tax_invoice_number' => $number,
        'file' => UploadedFile::fake()->createWithContent('faktur.pdf', "%PDF-1.7\nfixture\n%%EOF"),
    ];
    saveTaxNumber($invoice, '0100002612345628')->assertSessionHasNoErrors();
    $this->post($url, $payload('0100002612345629'))->assertSessionHasErrors('reference_number');
    $this->post($url, $payload('0100002612345628'))->assertSessionHasNoErrors();
    saveTaxNumber($invoice, '0100002612345629')->assertSessionHasErrors('tax_invoice_number');
    $this->post($url, [...$payload('0100002612345629'), 'replace_tax' => true])->assertSessionHasNoErrors();
    expect($invoice->fresh()->tax_invoice_number)->toBe('0100002612345629');
    expect(DB::table('invoice_tax_files')->where('invoice_id', $invoice->id)->orderBy('id')->pluck('number')->all())
        ->toBe(['0100002612345628', '0100002612345629']);
})->group('T-V3-TAX');
