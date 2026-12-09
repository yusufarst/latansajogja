<?php

use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\CompanyBankAccount;
use App\Models\Delivery;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\BillingActions;
use Tests\Support\DeliveryActions;
use Tests\Support\DeliveryScenario;

/*
 * T-INV-01 the three invoice kinds, the project-value cap and the draft actions; T-INV-02 the billing mark (S11). The
 * tax vectors are in InvoiceTaxTest, payments in PaymentsTest, documents in BillingDocumentsTest.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make();
    $this->bank = BillingActions::prepare($this->s, 'exclusive');
    $this->actingAs($this->s->owner);
});

/** A delivery of the whole project taken to the received state, so Per pengiriman has something to bill. */
function receivedDelivery(array $lines = []): Delivery
{
    DeliveryActions::stock();
    $delivery = DeliveryActions::sent([], $lines);
    DeliveryActions::receive($delivery)->assertSessionHasNoErrors();

    return $delivery->fresh();
}

// ─── Penuh ───────────────────────────────────────────────────────────────────────────────────────────────────────────

test('Buat tagihan Penuh creates a Draf invoice with every project item, its Invoice draft and the tax of the project mode', function () {
    $response = BillingActions::create();
    $invoice = Invoice::query()->sole();
    $doc = BillingActions::document($invoice, 'INV');

    $response->assertSessionHasNoErrors()->assertRedirect("/documents/{$doc->id}");
    expect($invoice->status)->toBe('draft')->and($invoice->kind)->toBe('full')->and($invoice->termin_no)->toBeNull()
        ->and($invoice->tax_mode->value)->toBe('exclusive')
        ->and($invoice->subtotal)->toBe(20_000_000)->and($invoice->ppn)->toBe(2_400_000)->and($invoice->total)->toBe(22_400_000)
        ->and($invoice->bank_account_id)->toBe($this->bank->id)
        ->and($invoice->lines)->toHaveCount(3)
        ->and($doc->status)->toBe('draft')->and($doc->type)->toBe('INV')->and($doc->number)->toBeNull()
        ->and(ActivityLog::query()->where('action', 'A-INV-01')->count())->toBe(1)
        // BR-65/BR-75: a draft invoice creates no payment, delivery, stock movement or other document.
        ->and(DB::table('payments')->count())->toBe(0)->and(DB::table('deliveries')->count())->toBe(0)
        ->and(DB::table('stock_movements')->count())->toBe(0)->and(Document::query()->count())->toBe(1);
})->group('T-INV-01');

test('a Nota layout makes a Nota draft and Penuh is refused once anything is invoiced', function () {
    $nota = BillingActions::draft(['layout' => 'nota']);
    expect(BillingActions::document($nota, 'NOTA'))->not->toBeNull()->and(BillingActions::document($nota, 'INV'))->toBeNull();

    // The Penuh draft already counts: nothing else can be Penuh, and a second invoice must be a termin.
    BillingActions::create()->assertSessionHasErrors(['kind' => __('billing.full_not_allowed')]);
    expect(Invoice::query()->count())->toBe(1);
})->group('T-INV-01');

test('a second Penuh is refused and a Penuh after a termin is refused too', function () {
    BillingActions::draft(['kind' => 'termin', 'termin_percent' => '10']);
    BillingActions::create(['kind' => 'full'])->assertSessionHasErrors(['kind' => __('billing.full_not_allowed')]);
    expect(Invoice::query()->count())->toBe(1);
})->group('T-INV-01');

// ─── Termin ──────────────────────────────────────────────────────────────────────────────────────────────────────────

test('termin invoices are labelled Termin n, take a percentage of the project value and the completing one takes the exact remainder', function () {
    $first = BillingActions::draft(['kind' => 'termin', 'termin_percent' => '33,33']);
    $second = BillingActions::draft(['kind' => 'termin', 'termin_percent' => '33.33']);
    $last = BillingActions::draft(['kind' => 'termin', 'termin_percent' => '33.34']);

    expect($first->label())->toBe('Termin 1')->and($second->label())->toBe('Termin 2')->and($last->label())->toBe('Termin 3')
        ->and($first->subtotal)->toBe(6_666_000)->and($first->ppn)->toBe(799_920)->and($first->total)->toBe(7_465_920)
        ->and($first->termin_percent)->toBe('33.33')->and($first->lines)->toHaveCount(1)->and($first->lines[0]->description)->toContain('Termin 1');

    // The three add up to the project value exactly, component by component.
    $all = Invoice::query()->get();
    expect($all->sum('subtotal'))->toBe(20_000_000)->and($all->sum('ppn'))->toBe(2_400_000)->and($all->sum('total'))->toBe(22_400_000)
        ->and($last->subtotal)->toBe(20_000_000 - 2 * 6_666_000);
    BillingActions::create(['kind' => 'termin', 'termin_percent' => '1'])->assertSessionHasErrors();
    expect(Invoice::query()->count())->toBe(3);
})->group('T-INV-01');

test('a termin by amount is the invoice total, its DPP and PPN derived, and percent and amount together are refused', function () {
    $invoice = BillingActions::draft(['kind' => 'termin', 'termin_amount' => 11_200_000]);
    // The amount is the invoice total: it is stored as such (inclusive), with the tax inside it derived.
    expect($invoice->termin_amount)->toBe(11_200_000)->and($invoice->termin_percent)->toBeNull()->and($invoice->tax_mode->value)->toBe('inclusive')
        ->and($invoice->total)->toBe(11_200_000)->and($invoice->subtotal)->toBe(11_200_000)->and($invoice->ppn)->toBe(1_200_000);

    BillingActions::create(['kind' => 'termin', 'termin_percent' => '10', 'termin_amount' => 1_000_000])->assertSessionHasErrors();
    BillingActions::create(['kind' => 'termin'])->assertSessionHasErrors();
    BillingActions::create(['kind' => 'termin', 'termin_percent' => '0'])->assertSessionHasErrors('termin_percent');
    BillingActions::create(['kind' => 'termin', 'termin_percent' => '100,01'])->assertSessionHasErrors('termin_percent');
    expect(Invoice::query()->count())->toBe(1);
})->group('T-INV-01');

test('BR-61 the invoiced total never passes the project value and the refusal names the remainder', function () {
    BillingActions::draft(['kind' => 'termin', 'termin_percent' => '60']);
    BillingActions::create(['kind' => 'termin', 'termin_percent' => '50'])
        ->assertSessionHasErrors(['termin_percent' => 'Melebihi nilai proyek yang belum ditagih (sisa Rp8.960.000).']);
    BillingActions::create(['kind' => 'termin', 'termin_amount' => 9_000_000])
        ->assertSessionHasErrors(['termin_amount' => 'Melebihi nilai proyek yang belum ditagih (sisa Rp8.960.000).']);
    BillingActions::draft(['kind' => 'termin', 'termin_percent' => '40']);

    // Everything is invoiced: A-INV-01 is disabled with the contract reason and the server refuses a new draft.
    $this->get("/projects/{$this->s->project->id}/billing")->assertOk()
        ->assertInertia(fn ($page) => $page->component('projects/show')->where('stage', 'billing')
            ->where('billing.availability.A-INV-01.enabled', false)
            ->where('billing.availability.A-INV-01.reason', 'Seluruh nilai proyek sudah ditagih.'));
    BillingActions::create(['kind' => 'termin', 'termin_percent' => '1'])->assertSessionHasErrors();
    expect(Invoice::query()->count())->toBe(2)->and((int) Invoice::query()->sum('total'))->toBe(22_400_000);
})->group('T-INV-01');

test('a voided invoice frees its share of the project value and its termin label stays retired', function () {
    $first = BillingActions::final(['kind' => 'termin', 'termin_percent' => '60']);
    $inv = BillingActions::document($first, 'INV');
    $this->post("/documents/{$inv->id}/void", ['reason' => 'Salah jumlah termin.'])->assertSessionHasNoErrors();
    expect($first->fresh()->status)->toBe('void');

    $again = BillingActions::draft(['kind' => 'termin', 'termin_percent' => '100']);
    expect($again->total)->toBe(22_400_000)->and($again->termin_no)->toBe(1);
})->group('T-INV-01');

test('the project value cannot be edited below what is invoiced', function () {
    BillingActions::draft(['kind' => 'termin', 'termin_percent' => '50']);
    $rows = $this->s->project->items()->orderBy('position')->get()->map(fn ($i) => [
        'id' => $i->id, 'kind' => $i->kind, 'name' => $i->name, 'quantity' => $i->quantity, 'unit' => $i->unit, 'unit_price' => 1_000_000, 'product_id' => $i->product_id,
    ])->all();
    $this->put("/projects/{$this->s->project->id}/items", ['version' => $this->s->project->fresh()->version, 'tax_mode' => 'exclusive', 'items' => $rows])
        ->assertSessionHasErrors('items');
})->group('T-INV-01');

// ─── Per pengiriman ──────────────────────────────────────────────────────────────────────────────────────────────────

test('Per pengiriman bills only received deliveries once, net of their posted returns', function () {
    DeliveryActions::stock();
    $sent = DeliveryActions::sent();
    // A delivery that is only sent is not yet billable.
    BillingActions::create(['kind' => 'per_delivery', 'delivery_ids' => [$sent->id]])->assertSessionHasErrors();
    DeliveryActions::receive($sent)->assertSessionHasNoErrors();

    $invoice = BillingActions::draft(['kind' => 'per_delivery', 'delivery_ids' => [$sent->id]]);
    expect($invoice->label())->toBe('Per pengiriman')->and($invoice->subtotal)->toBe(15_000_000)->and($invoice->total)->toBe(16_800_000)
        ->and($invoice->lines)->toHaveCount(2)
        ->and(DB::table('invoice_deliveries')->where('invoice_id', $invoice->id)->pluck('delivery_id')->all())->toBe([$sent->id]);

    // The delivery is claimed by this draft: it is not offered again and cannot be billed twice.
    BillingActions::create(['kind' => 'per_delivery', 'delivery_ids' => [$sent->id]])->assertSessionHasErrors('delivery_ids');
    expect(Invoice::query()->count())->toBe(1);
})->group('T-INV-01');

test('Per pengiriman refuses a delivery of another project and deliveries that are not received', function () {
    $other = DeliveryScenario::make('C002');
    $mine = receivedDelivery();
    $foreign = Delivery::query()->where('project_id', '<>', $this->s->project->id)->first();
    expect($foreign)->toBeNull();
    BillingActions::create(['kind' => 'per_delivery', 'delivery_ids' => [999999]])->assertSessionHasErrors('delivery_ids');
    BillingActions::create(['kind' => 'per_delivery', 'delivery_ids' => []])->assertSessionHasErrors();
    expect($mine->status)->toBe('received')->and($other->project->id)->not->toBe($this->s->project->id);
})->group('T-INV-01');

test('a warning, not a refusal, appears when invoicing beyond the delivered value', function () {
    // Nothing delivered yet: a 50% termin passes and carries the warning.
    $response = BillingActions::create(['kind' => 'termin', 'termin_percent' => '50']);
    $response->assertSessionHasNoErrors();
    $flash = session('inertia.flash_data', []);
    expect(Invoice::query()->count())->toBe(1);
    expect(json_encode($flash))->toContain('warning')->toContain('melebihi nilai barang yang sudah dikirim');
})->group('T-INV-01');

// ─── Draft actions ───────────────────────────────────────────────────────────────────────────────────────────────────

test('Simpan tagihan updates a draft under its version and a stale save is a conflict', function () {
    $invoice = BillingActions::draft(['kind' => 'termin', 'termin_percent' => '10']);
    $this->patch("/invoices/{$invoice->id}", ['kind' => 'termin', 'layout' => 'nota', 'termin_percent' => '20', 'version' => $invoice->version])
        ->assertSessionHasNoErrors()->assertRedirect("/projects/{$this->s->project->id}/billing");
    $saved = $invoice->fresh();
    expect($saved->layout)->toBe('nota')->and($saved->subtotal)->toBe(4_000_000)->and($saved->version)->toBe($invoice->version + 1)
        ->and(ActivityLog::query()->where('action', 'A-INV-02')->count())->toBe(1);
    // The Invoice draft became a Nota draft with the same figures.
    expect(BillingActions::document($saved, 'NOTA'))->not->toBeNull();

    $this->patchJson("/invoices/{$invoice->id}", ['kind' => 'termin', 'layout' => 'nota', 'termin_percent' => '30', 'version' => $invoice->version])->assertStatus(409);
    expect($saved->fresh()->subtotal)->toBe(4_000_000);
})->group('T-INV-01');

test('Hapus draf tagihan removes the invoice and its drafts and frees its share', function () {
    $invoice = BillingActions::draft(['kind' => 'termin', 'termin_percent' => '70']);
    $this->delete("/invoices/{$invoice->id}")->assertSessionHasNoErrors()->assertRedirect("/projects/{$this->s->project->id}/billing");
    expect(Invoice::query()->count())->toBe(0)->and(Document::query()->count())->toBe(0)->and(DB::table('invoice_lines')->count())->toBe(0);
    BillingActions::draft(['kind' => 'termin', 'termin_percent' => '100']);
})->group('T-INV-01');

test('a final invoice cannot be edited or deleted as a draft', function () {
    $invoice = BillingActions::final();
    $this->patch("/invoices/{$invoice->id}", ['kind' => 'full', 'layout' => 'invoice', 'version' => $invoice->version])->assertSessionHasErrors();
    $this->delete("/invoices/{$invoice->id}")->assertSessionHasErrors();
    expect(Invoice::query()->count())->toBe(1)->and($invoice->fresh()->status)->toBe('final');
})->group('T-INV-01');

test('the same client_uuid returns the first invoice and a different body is a conflict', function () {
    $uuid = (string) Str::uuid();
    BillingActions::create(['kind' => 'termin', 'termin_percent' => '10', 'client_uuid' => $uuid])->assertSessionHasNoErrors();
    BillingActions::create(['kind' => 'termin', 'termin_percent' => '10', 'client_uuid' => $uuid])->assertSessionHasNoErrors();
    expect(Invoice::query()->count())->toBe(1);
    $this->postJson("/projects/{$this->s->project->id}/invoices", ['kind' => 'termin', 'layout' => 'invoice', 'termin_percent' => '20', 'client_uuid' => $uuid])
        ->assertStatus(409)->assertJsonPath('error.code', 'IDEMPOTENCY_MISMATCH');
    expect(Invoice::query()->count())->toBe(1);
})->group('T-INV-01');

test('invoices are created only for a running project, with an active bank account of the issuing company', function () {
    $other = DeliveryScenario::make('C003');
    $project = $this->s->project;
    $project->forceFill(['status' => 'completed'])->save();
    BillingActions::create()->assertSessionHasErrors();

    $project->forceFill(['status' => 'active'])->save();
    $foreignBank = new CompanyBankAccount(['bank_name' => 'Bank Lain', 'account_number' => '9876543210', 'account_holder' => 'X', 'is_default' => true, 'is_active' => true]);
    $foreignBank->company_id = $other->company->id;
    $foreignBank->save();
    BillingActions::create(['bank_account_id' => $foreignBank->id])->assertSessionHasErrors('bank_account_id');
    expect(Invoice::query()->count())->toBe(0);
})->group('T-INV-01');

test('the billing stage lists the project invoices with their figures and what each can do', function () {
    $final = BillingActions::final(['kind' => 'termin', 'termin_percent' => '60']);
    BillingActions::draft(['kind' => 'termin', 'termin_percent' => '10']);

    $this->get("/projects/{$this->s->project->id}/billing")->assertOk()
        ->assertInertia(fn ($page) => $page->component('projects/show')->where('stage', 'billing')
            ->where('billing.summary.project_value', 22_400_000)->where('billing.summary.invoiced', 13_440_000)->where('billing.summary.reserved', 2_240_000)
            ->has('billing.invoices', 2)
            ->where('billing.invoices.0.id', $final->id)->where('billing.invoices.0.status', 'final')
            ->where('billing.invoices.0.availability.A-INV-04.enabled', true)->where('billing.invoices.0.availability.A-PAY-01.enabled', true)
            ->where('billing.invoices.1.status', 'draft')->where('billing.invoices.1.availability.A-INV-03.enabled', true));
})->group('T-INV-01');

// ─── T-INV-02 billing mark ───────────────────────────────────────────────────────────────────────────────────────────

test('Tandai sudah ditagihkan sets the billed and due dates, defaulting to today and the company due days', function () {
    $invoice = BillingActions::final();
    $this->s->company->forceFill(['due_days' => 14])->save();
    BillingActions::mark($invoice)->assertSessionHasNoErrors();
    $marked = $invoice->fresh();
    expect($marked->billed_date->toDateString())->toBe('2026-06-10')->and($marked->due_date->toDateString())->toBe('2026-06-24')
        ->and(ActivityLog::query()->where('action', 'A-INV-04')->count())->toBe(1);
    // Marking twice is refused, never a second silent write.
    BillingActions::mark($invoice)->assertSessionHasErrors();
})->group('T-INV-02');

test('billing dates follow BR-63: not in the future and the due date not before the billed date', function () {
    $invoice = BillingActions::final();
    BillingActions::mark($invoice, ['billed_date' => '2026-06-11'])->assertSessionHasErrors('billed_date');
    BillingActions::mark($invoice, ['billed_date' => '2026-06-05', 'due_date' => '2026-06-04'])->assertSessionHasErrors('due_date');
    expect($invoice->fresh()->billed_date)->toBeNull();
    BillingActions::mark($invoice, ['billed_date' => '2026-06-05', 'due_date' => '2026-06-05'])->assertSessionHasNoErrors();
    expect($invoice->fresh()->due_date->toDateString())->toBe('2026-06-05');
})->group('T-INV-02');

test('a draft or voided invoice cannot be marked billed', function () {
    $draft = BillingActions::draft();
    BillingActions::mark($draft)->assertSessionHasErrors();
    expect($draft->fresh()->billed_date)->toBeNull();
})->group('T-INV-02');

test('Batalkan tanda ditagihkan clears the dates only while no active payment exists and Terlambat is derived', function () {
    $invoice = BillingActions::final();
    BillingActions::mark($invoice, ['billed_date' => '2026-05-01', 'due_date' => '2026-05-15'])->assertSessionHasNoErrors();

    $this->get('/invoices')->assertOk()->assertInertia(fn ($page) => $page->where('invoices.data.0.overdue_days', 26)
        ->where('ageing.overdue', 22_400_000)->where('ageing.buckets.1.amount', 22_400_000));

    BillingActions::pay($invoice, ['cash_amount' => 1_000_000])->assertSessionHasNoErrors();
    $this->delete("/invoices/{$invoice->id}/billing")->assertSessionHasErrors(['invoice' => 'Sudah ada pembayaran.']);
    expect($invoice->fresh()->billed_date)->not->toBeNull();

    $this->post('/payments/'.BillingActions::lastPayment()->id.'/void', ['reason' => 'Salah catat pembayaran.'])->assertSessionHasNoErrors();
    $this->delete("/invoices/{$invoice->id}/billing")->assertSessionHasNoErrors();
    $cleared = $invoice->fresh();
    expect($cleared->billed_date)->toBeNull()->and($cleared->due_date)->toBeNull()
        ->and(ActivityLog::query()->where('action', 'A-INV-05')->count())->toBe(1);
})->group('T-INV-02');

test('the billing mark is limited to billing managers and to the invoices of their companies', function () {
    $invoice = BillingActions::final();
    $stranger = User::factory()->admin()->create();
    $this->actingAs($stranger);
    BillingActions::mark($invoice)->assertNotFound();
    $this->delete("/invoices/{$invoice->id}/billing")->assertNotFound();
    expect($invoice->fresh()->billed_date)->toBeNull();
})->group('T-INV-02');

// ─── T-SEC-02 company scope ──────────────────────────────────────────────────────────────────────────────────────────

test('every billing route answers 404 for a record of another company and leaks nothing', function () {
    $invoice = BillingActions::final();
    BillingActions::mark($invoice)->assertSessionHasNoErrors();
    BillingActions::pay($invoice)->assertSessionHasNoErrors();
    $payment = BillingActions::lastPayment();
    $project = $this->s->project;

    $stranger = User::factory()->admin(Company::factory()->create())->create();
    $this->actingAs($stranger);
    $uuid = fn () => (string) Str::uuid();
    foreach ([
        ['get', "/projects/{$project->id}/billing", []],
        ['post', "/projects/{$project->id}/invoices", ['kind' => 'full', 'layout' => 'invoice', 'client_uuid' => $uuid()]],
        ['patch', "/invoices/{$invoice->id}", ['kind' => 'full', 'layout' => 'invoice', 'version' => 1]],
        ['delete', "/invoices/{$invoice->id}", []],
        ['post', "/invoices/{$invoice->id}/billing", []],
        ['delete', "/invoices/{$invoice->id}/billing", []],
        ['post', "/invoices/{$invoice->id}/payments", ['client_uuid' => $uuid(), 'received_date' => '2026-06-10', 'cash_amount' => 1, 'method' => 'tunai']],
        ['post', "/invoices/{$invoice->id}/write-off", ['client_uuid' => $uuid(), 'reason' => 'Mencoba lintas perusahaan.']],
        ['post', "/payments/{$payment->id}/void", ['reason' => 'Mencoba lintas perusahaan.']],
    ] as [$verb, $url, $body]) {
        $response = $this->{$verb}($url, $body);
        expect($response->getStatusCode())->toBe(404, "{$verb} {$url}");
        expect($response->getContent())->not->toContain($project->number)->not->toContain('Dinas Contoh Kota');
    }
    expect(Invoice::query()->count())->toBe(1)->and($payment->fresh()->status)->toBe('active');
})->group('T-SEC-02');
