<?php

use App\Domain\Purchases\ProjectCost;
use App\Models\ActivityLog;
use App\Models\Attachment;
use App\Models\Client;
use App\Models\Company;
use App\Models\Product;
use App\Models\Project;
use App\Models\ProjectCostEntry;
use App\Models\Purchase;
use App\Models\PurchasePayment;
use App\Models\Supplier;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Support\BillingActions;
use Tests\Support\DeliveryScenario;
use Tests\Support\StockChecks;

/*
 * T-PUR-03 supplier payments (A-PUR-05, A-PUR-06; BR-81): the derived status, the overpayment confirmation, voiding with a
 * reason, idempotency and the cancel precondition of A-PUR-07; other project costs (A-PUR-08, A-PUR-09; BR-82); the
 * project cost of BR-83 and *Uang keluar* (docs/01 §6) on S-29 Biaya & Pembelian (S17).
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make();
    $this->supplier = Supplier::factory()->create(['name' => 'CV Pemasok Contoh', 'address' => 'Jl. Pemasok No. 5', 'city' => 'Sleman']);
    $this->actingAs($this->s->owner);
});

/** A purchase of the scenario company: one free-text line worth `amount` unless lines are given. @param array<string, mixed> $overrides */
function supplierPurchase(array $overrides = [], int $amount = 500_000): Purchase
{
    test()->post('/purchases', [
        'company_id' => test()->s->company->id,
        'client_uuid' => (string) Str::uuid(),
        'supplier_id' => test()->supplier->id,
        'project_id' => null,
        'tax_mode' => 'none',
        'order_date' => '2026-06-09',
        'requested_delivery_date' => null,
        'delivery_address' => null,
        'po_title' => 'Surat Pesanan',
        'notes' => null,
        'lines' => [
            ['product_id' => null, 'project_item_id' => null, 'name' => 'Jasa angkut contoh', 'specification' => null,
                'quantity' => '1', 'unit' => 'kali', 'unit_price' => $amount, 'into_stock' => false],
        ],
        ...$overrides,
    ])->assertSessionHasNoErrors();

    return Purchase::query()->latest('id')->firstOrFail();
}

/** @param array<string, mixed> $overrides */
function paySupplier(Purchase $purchase, array $overrides = []): TestResponse
{
    return test()->post("/purchases/{$purchase->id}/payments", [
        'client_uuid' => (string) Str::uuid(), 'paid_date' => '2026-06-10', 'amount' => 100_000, 'method' => 'transfer',
        'reference' => null, ...$overrides,
    ]);
}

/** @param array<string, mixed> $overrides */
function addCost(Project $project, array $overrides = []): TestResponse
{
    return test()->post("/projects/{$project->id}/costs", [
        'client_uuid' => (string) Str::uuid(), 'cost_date' => '2026-06-10', 'category' => 'pengiriman',
        'description' => 'Ongkos kirim ke lokasi', 'amount' => 150_000, ...$overrides,
    ]);
}

function supplierBalance(Purchase $purchase): object
{
    return DB::table('purchase_balances')->where('purchase_id', $purchase->id)->first();
}

// ─── Supplier payments ───────────────────────────────────────────────────────────────────────────────────────────────

test('Catat pembayaran ke supplier: Belum dibayar, Dibayar sebagian, Lunas, with the remainder on the list and the detail', function () {
    $purchase = supplierPurchase();
    expect(supplierBalance($purchase)->payment_status)->toBe('unpaid')->and((int) supplierBalance($purchase)->remaining)->toBe(500_000);
    $this->get("/purchases/{$purchase->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('balance.status_label', 'Belum dibayar')->where('balance.remaining', 500_000)->has('payments', 0)
        ->where('availability.A-PUR-05.visible', true)->where('availability.A-PUR-05.enabled', true));

    paySupplier($purchase, ['amount' => 200_000, 'reference' => 'TRF-001'])
        ->assertSessionHasNoErrors()->assertRedirect("/purchases/{$purchase->id}");
    expect(json_encode(session('inertia.flash_data')))->toContain('Pembayaran ke supplier dicatat.');
    $payment = PurchasePayment::query()->sole();
    expect($payment->company_id)->toBe($this->s->company->id)->and($payment->purchase_id)->toBe($purchase->id)
        ->and($payment->amount)->toBe(200_000)->and($payment->status)->toBe('active')->and($payment->reference)->toBe('TRF-001')
        ->and($payment->created_by)->toBe($this->s->owner->id)
        ->and(supplierBalance($purchase)->payment_status)->toBe('partial')->and((int) supplierBalance($purchase)->paid)->toBe(200_000)
        ->and(ActivityLog::query()->where('action', 'A-PUR-05')->where('subject_id', $payment->id)->count())->toBe(1);

    $this->get('/purchases')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('purchases.data.0.remaining', 300_000)->where('purchases.data.0.payment_status_label', 'Dibayar sebagian'));
    $this->get("/purchases/{$purchase->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('balance.paid', 200_000)->where('balance.remaining', 300_000)->where('balance.status_label', 'Dibayar sebagian')
        ->has('payments', 1)->where('payments.0.amount', 200_000)->where('payments.0.method_label', 'Transfer')
        ->where('payments.0.reference', 'TRF-001')->where('payments.0.availability.A-PUR-06.enabled', true));

    paySupplier($purchase, ['amount' => 300_000, 'method' => 'tunai'])->assertSessionHasNoErrors();
    expect(supplierBalance($purchase)->payment_status)->toBe('paid')->and((int) supplierBalance($purchase)->remaining)->toBe(0);
    $this->get('/purchases')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('purchases.data.0.remaining', 0)->where('purchases.data.0.payment_status_label', 'Lunas'));
})->group('T-PUR-03');

test('a payment above the remainder needs the confirmation; dates, amounts and methods are validated', function () {
    $purchase = supplierPurchase();
    paySupplier($purchase, ['amount' => 400_000])->assertSessionHasNoErrors();

    paySupplier($purchase, ['amount' => 150_000])->assertSessionHasErrors('overpayment_confirmed');
    expect(PurchasePayment::query()->count())->toBe(1);
    paySupplier($purchase, ['amount' => 150_000, 'overpayment_confirmed' => true])->assertSessionHasNoErrors();
    expect(supplierBalance($purchase)->payment_status)->toBe('paid')->and((int) supplierBalance($purchase)->remaining)->toBe(-50_000);
    // The list never shows a negative remainder.
    $this->get('/purchases')->assertInertia(fn (AssertableInertia $page) => $page->where('purchases.data.0.remaining', 0));

    $other = supplierPurchase();
    paySupplier($other, ['paid_date' => '2026-06-11'])->assertSessionHasErrors('paid_date');
    paySupplier($other, ['paid_date' => '10-06-2026'])->assertSessionHasErrors('paid_date');
    paySupplier($other, ['amount' => 0])->assertSessionHasErrors('amount');
    paySupplier($other, ['amount' => -5])->assertSessionHasErrors('amount');
    paySupplier($other, ['amount' => '12.5'])->assertSessionHasErrors('amount');
    paySupplier($other, ['method' => 'barter'])->assertSessionHasErrors('method');
    paySupplier($other, ['client_uuid' => 'bukan-uuid'])->assertSessionHasErrors('client_uuid');
    paySupplier($other, ['reference' => str_repeat('x', 201)])->assertSessionHasErrors('reference');
    expect(PurchasePayment::query()->where('purchase_id', $other->id)->count())->toBe(0);
})->group('T-PUR-03');

test('recording is idempotent on client_uuid; the same key with other data is a 409', function () {
    $purchase = supplierPurchase();
    $uuid = (string) Str::uuid();
    paySupplier($purchase, ['client_uuid' => $uuid, 'amount' => 120_000])->assertSessionHasNoErrors();
    paySupplier($purchase, ['client_uuid' => $uuid, 'amount' => 120_000])->assertSessionHasNoErrors();
    expect(PurchasePayment::query()->count())->toBe(1)->and(ActivityLog::query()->where('action', 'A-PUR-05')->count())->toBe(1);
    $this->postJson("/purchases/{$purchase->id}/payments", [
        'client_uuid' => $uuid, 'paid_date' => '2026-06-10', 'amount' => 130_000, 'method' => 'transfer',
    ])->assertStatus(409)->assertJsonPath('error.code', 'IDEMPOTENCY_MISMATCH');
    expect(PurchasePayment::query()->count())->toBe(1);
})->group('T-PUR-03');

test('Batalkan pembayaran supplier needs a reason, recomputes the status and is a fact the database keeps', function () {
    $purchase = supplierPurchase();
    paySupplier($purchase, ['amount' => 500_000])->assertSessionHasNoErrors();
    $payment = PurchasePayment::query()->sole();
    expect(supplierBalance($purchase)->payment_status)->toBe('paid');

    $this->post("/purchase-payments/{$payment->id}/void", ['reason' => 'pendek'])->assertSessionHasErrors('reason');
    $this->post("/purchase-payments/{$payment->id}/void", ['reason' => str_repeat('a', 501)])->assertSessionHasErrors('reason');
    $reason = 'Salah nominal, dicatat ulang';
    $this->post("/purchase-payments/{$payment->id}/void", ['reason' => $reason])
        ->assertSessionHasNoErrors()->assertRedirect("/purchases/{$purchase->id}");
    expect(json_encode(session('inertia.flash_data')))->toContain('Pembayaran supplier dibatalkan.');
    $payment->refresh();
    expect($payment->status)->toBe('void')->and($payment->void_reason)->toBe($reason)->and($payment->voided_by)->toBe($this->s->owner->id)
        ->and($payment->voided_at)->not->toBeNull()
        ->and(supplierBalance($purchase)->payment_status)->toBe('unpaid')->and((int) supplierBalance($purchase)->remaining)->toBe(500_000)
        ->and(ActivityLog::query()->where('action', 'A-PUR-06')->where('subject_id', $payment->id)->value('reason'))->toBe($reason);
    $this->get("/purchases/{$purchase->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('payments.0.status', 'void')->where('payments.0.status_label', 'Dibatalkan')->where('payments.0.void_reason', $reason)
        ->where('payments.0.availability.A-PUR-06.visible', false));

    // A second void is refused; the row is never edited back or deleted (docs/03 §6). Each refused statement runs in a
    // savepoint, so the test transaction stays usable.
    $this->post("/purchase-payments/{$payment->id}/void", ['reason' => $reason])->assertSessionHasErrors('payment');
    expect(fn () => DB::transaction(fn () => DB::table('purchase_payments')->where('id', $payment->id)->update(['status' => 'active'])))->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => DB::table('purchase_payments')->where('id', $payment->id)->delete()))->toThrow(QueryException::class);
    paySupplier($purchase, ['amount' => 50_000])->assertSessionHasNoErrors();
    $active = PurchasePayment::query()->where('status', 'active')->sole();
    expect(fn () => DB::transaction(fn () => DB::table('purchase_payments')->where('id', $active->id)->update(['amount' => 60_000])))->toThrow(QueryException::class);
})->group('T-PUR-03');

test('a purchase with an active supplier payment cannot be cancelled until the payment is voided (A-PUR-07)', function () {
    $purchase = supplierPurchase();
    paySupplier($purchase)->assertSessionHasNoErrors();
    $this->get("/purchases/{$purchase->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('availability.A-PUR-07.enabled', false)
        ->where('availability.A-PUR-07.reason', 'Batalkan pembayaran ke supplier dan penerimaan barang terlebih dahulu.'));
    $this->post("/purchases/{$purchase->id}/cancel", ['reason' => 'Supplier tidak sanggup memenuhi'])->assertSessionHasErrors('reason');
    expect($purchase->fresh()->status)->toBe('draft');

    $payment = PurchasePayment::query()->sole();
    $this->post("/purchase-payments/{$payment->id}/void", ['reason' => 'Uang muka dikembalikan supplier'])->assertSessionHasNoErrors();
    $this->post("/purchases/{$purchase->id}/cancel", ['reason' => 'Supplier tidak sanggup memenuhi'])->assertSessionHasNoErrors();
    expect($purchase->fresh()->status)->toBe('cancelled');

    // A cancelled purchase takes no payment.
    paySupplier($purchase)->assertSessionHasErrors('purchase');
    $this->get("/purchases/{$purchase->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('availability.A-PUR-05.visible', false));
})->group('T-PUR-03');

test('the proof of a project purchase payment is a project upload; a purchase for stock records no file', function () {
    $purchase = supplierPurchase(['project_id' => $this->s->project->id]);
    $file = UploadedFile::fake()->createWithContent('bukti.pdf', "%PDF-1.4\n1 0 obj << >> endobj\ntrailer << >>\n%%EOF\n");
    paySupplier($purchase, ['proof' => $file, 'reference' => 'TRF-9'])->assertSessionHasNoErrors();
    $payment = PurchasePayment::query()->sole();
    $proof = Attachment::query()->findOrFail($payment->proof_attachment_id);
    expect($proof->project_id)->toBe($this->s->project->id)->and($proof->kind)->toBe('bukti_transfer')
        ->and($proof->reference_number)->toBe('TRF-9')->and($proof->proofOf())->toBe('pembayaran');
    $this->delete("/attachments/{$proof->id}")->assertSessionHasErrors('attachment');

    $stock = supplierPurchase();
    paySupplier($stock, ['proof' => UploadedFile::fake()->createWithContent('bukti.pdf', "%PDF-1.4\n1 0 obj << >> endobj\ntrailer << >>\n%%EOF\n")])->assertSessionHasErrors('proof');
    expect(PurchasePayment::query()->where('purchase_id', $stock->id)->count())->toBe(0);
})->group('T-PUR-03');

test('supplier payments and costs bind inside the company scope and need purchases.manage', function () {
    $foreign = DeliveryScenario::make('C002');
    $purchase = supplierPurchase(['company_id' => $foreign->company->id]);
    paySupplier($purchase)->assertSessionHasNoErrors();
    $payment = PurchasePayment::query()->sole();
    addCost($foreign->project)->assertSessionHasNoErrors();
    $cost = ProjectCostEntry::query()->sole();

    $admin = User::factory()->admin([$this->s->company])->create();
    $this->actingAs($admin);
    paySupplier($purchase)->assertNotFound();
    $this->post("/purchase-payments/{$payment->id}/void", ['reason' => 'Bukan perusahaan saya'])->assertNotFound();
    addCost($foreign->project)->assertNotFound();
    $this->delete("/project-costs/{$cost->id}")->assertNotFound();

    $limited = User::factory()->admin([$this->s->company, $foreign->company])->create(['can_purchases' => false]);
    $this->actingAs($limited);
    paySupplier($purchase)->assertForbidden();
    $this->post("/purchase-payments/{$payment->id}/void", ['reason' => 'Tidak punya izin pembelian'])->assertForbidden();
    addCost($foreign->project)->assertForbidden();
    $this->delete("/project-costs/{$cost->id}")->assertForbidden();
    expect(PurchasePayment::query()->count())->toBe(1)->and(ProjectCostEntry::query()->count())->toBe(1)
        ->and($payment->fresh()->status)->toBe('active');
})->group('T-PUR-03');

// ─── Other costs ─────────────────────────────────────────────────────────────────────────────────────────────────────

test('Catat biaya lain adds a cost with its proof; Hapus biaya deletes it with its values in the activity log', function () {
    $project = $this->s->project;
    addCost($project, ['category' => 'perjalanan', 'description' => 'Bensin survei lokasi', 'amount' => 75_000,
        'proof' => UploadedFile::fake()->createWithContent('nota.pdf', "%PDF-1.4\n1 0 obj << >> endobj\ntrailer << >>\n%%EOF\n")])
        ->assertSessionHasNoErrors()->assertRedirect("/projects/{$project->id}/costs");
    expect(json_encode(session('inertia.flash_data')))->toContain('Biaya dicatat.');
    $cost = ProjectCostEntry::query()->sole();
    expect($cost->company_id)->toBe($this->s->company->id)->and($cost->project_id)->toBe($project->id)->and($cost->amount)->toBe(75_000)
        ->and($cost->category)->toBe('perjalanan')->and($cost->cost_date->toDateString())->toBe('2026-06-10')
        ->and(Attachment::query()->findOrFail($cost->proof_attachment_id)->project_id)->toBe($project->id)
        ->and(ActivityLog::query()->where('action', 'A-PUR-08')->where('subject_id', $cost->id)->count())->toBe(1);

    $this->get("/projects/{$project->id}/costs")->assertInertia(fn (AssertableInertia $page) => $page
        ->has('costs.other_costs', 1)->where('costs.other_costs.0.category_label', 'Perjalanan')
        ->where('costs.other_costs.0.description', 'Bensin survei lokasi')->where('costs.other_costs.0.amount', 75_000)
        ->where('costs.summary.other_costs_total', 75_000)->where('costs.summary.money_out_total', 75_000)
        ->where('costs.summary.cost_total', 75_000)->where('costs.availability.A-PUR-08.enabled', true));

    $this->delete("/project-costs/{$cost->id}")->assertSessionHasNoErrors()->assertRedirect("/projects/{$project->id}/costs");
    expect(json_encode(session('inertia.flash_data')))->toContain('Biaya dihapus.');
    expect(ProjectCostEntry::query()->count())->toBe(0);
    $log = ActivityLog::query()->where('action', 'A-PUR-09')->where('subject_id', $cost->id)->sole();
    expect(json_encode($log->changes))->toContain('Bensin survei lokasi')->toContain('75000');
    $this->get("/projects/{$project->id}/costs")->assertInertia(fn (AssertableInertia $page) => $page
        ->has('costs.other_costs', 0)->where('costs.summary.other_costs_total', 0)->where('costs.summary.cost_total', 0));
})->group('T-PUR-03');

test('Catat biaya lain validates its fields, is idempotent and is refused on a cancelled project', function () {
    $project = $this->s->project;
    addCost($project, ['cost_date' => '2026-06-11'])->assertSessionHasErrors('cost_date');
    addCost($project, ['category' => 'hiburan'])->assertSessionHasErrors('category');
    addCost($project, ['description' => '   '])->assertSessionHasErrors('description');
    addCost($project, ['description' => str_repeat('x', 501)])->assertSessionHasErrors('description');
    addCost($project, ['amount' => 0])->assertSessionHasErrors('amount');
    addCost($project, ['amount' => '1.5'])->assertSessionHasErrors('amount');
    expect(ProjectCostEntry::query()->count())->toBe(0);

    $uuid = (string) Str::uuid();
    addCost($project, ['client_uuid' => $uuid])->assertSessionHasNoErrors();
    addCost($project, ['client_uuid' => $uuid])->assertSessionHasNoErrors();
    expect(ProjectCostEntry::query()->count())->toBe(1);
    $this->postJson("/projects/{$project->id}/costs", [
        'client_uuid' => $uuid, 'cost_date' => '2026-06-10', 'category' => 'pengiriman', 'description' => 'Ongkos kirim ke lokasi', 'amount' => 1,
    ])->assertStatus(409)->assertJsonPath('error.code', 'IDEMPOTENCY_MISMATCH');

    $project->forceFill(['status' => 'cancelled', 'cancel_reason' => 'Dibatalkan oleh klien', 'cancelled_at' => now()])->save();
    addCost($project)->assertSessionHasErrors('project');
    $this->get("/projects/{$project->id}/costs")->assertInertia(fn (AssertableInertia $page) => $page->where('costs.availability.A-PUR-08.visible', false));
    expect(ProjectCostEntry::query()->count())->toBe(1);
})->group('T-PUR-03');

// ─── BR-83 project cost and Uang keluar ──────────────────────────────────────────────────────────────────────────────

test('Biaya follows BR-83: stock issued net of cancellations, direct purchase lines without PKP PPN, other costs and fee deductions', function () {
    $s = $this->s;
    BillingActions::prepare($s, 'exclusive');
    $pen = Product::factory()->create(['name' => 'Pulpen Hitam', 'unit' => 'pcs', 'kind' => 'goods', 'track_stock' => true]);

    // Stock issued Untuk proyek: 10 @ 2.500 out, then an issue of 2 cancelled → 25.000.
    StockChecks::stock($s->company, $pen, '20', 2_500);
    StockChecks::issue($s->company, [['product_id' => $pen->id, 'quantity' => '10']], ['reason' => 'project', 'project_id' => $s->project->id])->assertSessionHasNoErrors();
    StockChecks::issue($s->company, [['product_id' => $pen->id, 'quantity' => '2']], ['reason' => 'project', 'project_id' => $s->project->id])->assertSessionHasNoErrors();
    $cancelled = DB::table('stock_records')->where('type', 'issue')->orderByDesc('id')->value('id');
    $this->post("/stock/records/{$cancelled}/cancel", ['reason' => 'Salah pilih proyek'])->assertSessionHasNoErrors();
    expect(StockChecks::projectIssueCost($s->project->id))->toBe(25_000);

    // A PKP purchase with PPN included: a direct line of 1.120.000 and an into-stock line of 560.000. PPN 180.000 is
    // spread over the lines, so the direct line costs 1.000.000; the into-stock line is cost only once issued.
    $inclusive = supplierPurchase(['project_id' => $s->project->id, 'tax_mode' => 'inclusive', 'lines' => [
        ['product_id' => null, 'project_item_id' => null, 'name' => 'Kabel langsung ke lokasi', 'specification' => null,
            'quantity' => '1', 'unit' => 'roll', 'unit_price' => 1_120_000, 'into_stock' => false],
        ['product_id' => $pen->id, 'project_item_id' => null, 'name' => 'Pulpen Hitam', 'specification' => null,
            'quantity' => '224', 'unit' => 'pcs', 'unit_price' => 2_500, 'into_stock' => true],
    ]]);
    expect($inclusive->ppn)->toBe(180_000)->and($inclusive->total)->toBe(1_680_000);
    // A purchase with PPN added on top: the line amount is already without PPN.
    $exclusive = supplierPurchase(['project_id' => $s->project->id, 'tax_mode' => 'exclusive'], 300_000);
    expect($exclusive->total)->toBe(336_000);
    // A cancelled purchase is no cost.
    $dropped = supplierPurchase(['project_id' => $s->project->id], 999_000);
    $this->post("/purchases/{$dropped->id}/cancel", ['reason' => 'Tidak jadi dibeli'])->assertSessionHasNoErrors();

    // Other costs and the fee-type deductions of the client's payments; taxes withheld are no cost.
    addCost($s->project, ['amount' => 150_000])->assertSessionHasNoErrors();
    $invoice = BillingActions::final();
    BillingActions::pay($invoice, ['cash_amount' => 20_000_000, 'deductions' => [
        ['type' => 'fee_marketplace', 'amount' => 200_000], ['type' => 'biaya_bank', 'amount' => 6_500],
        ['type' => 'pembulatan', 'amount' => 500], ['type' => 'pph_22', 'amount' => 300_000],
    ]])->assertSessionHasNoErrors();
    BillingActions::pay($invoice, ['cash_amount' => 0, 'overpayment_confirmed' => true, 'deductions' => [['type' => 'biaya_bank', 'amount' => 99_000]]])
        ->assertSessionHasNoErrors();
    $voided = BillingActions::lastPayment();
    $this->post("/payments/{$voided->id}/void", ['reason' => 'Dicatat dua kali'])->assertSessionHasNoErrors();

    // Supplier payments are money out, never cost (the purchase lines are).
    paySupplier($inclusive, ['amount' => 1_000_000])->assertSessionHasNoErrors();
    paySupplier($exclusive, ['amount' => 336_000])->assertSessionHasNoErrors();
    paySupplier($exclusive, ['amount' => 1, 'overpayment_confirmed' => true])->assertSessionHasNoErrors();
    $this->post('/purchase-payments/'.PurchasePayment::query()->latest('id')->value('id').'/void', ['reason' => 'Salah ketik nominal'])->assertSessionHasNoErrors();

    $cost = ProjectCost::of($s->project);
    expect($cost)->toBe([
        'stock_issued' => 25_000,
        'direct_lines' => 1_300_000,
        'other_costs' => 150_000,
        'fees' => 207_000,
        'total' => 1_682_000,
        'incomplete' => false,
    ]);
    expect(ProjectCost::moneyOut($s->project))->toBe(['supplier_payments' => 1_336_000, 'other_costs' => 150_000, 'total' => 1_486_000]);

    $this->get("/projects/{$s->project->id}/costs")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('costs.summary.stock_issued_total', 25_000)->where('costs.summary.direct_lines_total', 1_300_000)
        ->where('costs.summary.other_costs_total', 150_000)->where('costs.summary.fees_total', 207_000)
        ->where('costs.summary.cost_total', 1_682_000)->where('costs.summary.supplier_paid_total', 1_336_000)
        ->where('costs.summary.money_out_total', 1_486_000)->where('costs.summary.purchases_total', 2_016_000));
})->group('T-PUR-03');

test('each project has its own cost; nothing leaks across projects', function () {
    $other = Project::factory()->for($this->s->company)->for(Client::factory()->create())->active()->create(['title' => 'Proyek lain contoh']);
    addCost($other, ['amount' => 40_000])->assertSessionHasNoErrors();
    supplierPurchase(['project_id' => $other->id], 10_000);
    expect(ProjectCost::of($this->s->project)['total'])->toBe(0)->and(ProjectCost::of($other)['total'])->toBe(50_000);
})->group('T-PUR-03');
