<?php

use App\Domain\Money\TaxCalculator;
use App\Domain\Numbering\NumberingGuard;
use App\Enums\TaxMode;
use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\Company;
use App\Models\CompanySignatory;
use App\Models\Document;
use App\Models\Product;
use App\Models\Project;
use App\Models\Purchase;
use App\Models\PurchaseLine;
use App\Models\Supplier;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Smalot\PdfParser\Parser;

/*
 * T-PUR-01 purchases with or without a project, the PO draft, final and drift badge, *Tandai dipesan* and VR-03;
 * T-PUR-02 cancellation (S7). Receipts (S8) and supplier payments (T-PUR-03) add their own checks.
 */

beforeEach(function () {
    Storage::fake('local');
    NumberingGuard::raise(0);
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->company = buyingCompany('C001');
    $this->supplier = Supplier::factory()->create(['name' => 'CV Pemasok Contoh', 'address' => 'Jl. Pemasok No. 5', 'city' => 'Sleman']);
    $this->tracked = Product::factory()->create(['name' => 'Kertas A4 80 g', 'unit' => 'rim', 'kind' => 'goods', 'track_stock' => true]);
    $this->untracked = Product::factory()->create(['name' => 'Map Plastik', 'unit' => 'pcs', 'kind' => 'goods', 'track_stock' => false]);
    $this->owner = User::factory()->owner()->create();
    $this->actingAs($this->owner);
});

function buyingCompany(string $code): Company
{
    $company = Company::factory()->create([
        'code' => $code, 'legal_name' => "CV Contoh {$code}", 'legal_form' => 'CV', 'address' => 'Jl. Contoh No. 1',
        'city' => 'Yogyakarta', 'phone' => '0274 000000', 'email' => 'kantor@example.test', 'po_title' => 'Surat Pesanan',
    ]);
    $signatory = new CompanySignatory(['name' => 'Penanda Contoh', 'position' => 'Direktur', 'is_default' => true]);
    $signatory->company_id = $company->id;
    $signatory->save();

    return $company;
}

/** @return array<string, mixed> */
function purchasePayload(array $overrides = []): array
{
    return [
        'company_id' => test()->company->id,
        'client_uuid' => (string) Str::uuid(),
        'supplier_id' => test()->supplier->id,
        'project_id' => null,
        'tax_mode' => 'none',
        'order_date' => '2026-06-09',
        'requested_delivery_date' => '2026-06-15',
        'delivery_address' => 'Gudang Contoh, Yogyakarta',
        'po_title' => 'Surat Pesanan',
        'notes' => 'Catatan internal contoh',
        'lines' => [
            ['product_id' => test()->tracked->id, 'project_item_id' => null, 'name' => 'Kertas A4 80 g', 'specification' => null,
                'quantity' => '10', 'unit' => 'rim', 'unit_price' => 52_000, 'into_stock' => true],
            ['product_id' => null, 'project_item_id' => null, 'name' => 'Ongkos bongkar', 'specification' => 'Satu kali',
                'quantity' => '1.5', 'unit' => 'jam', 'unit_price' => 30_001, 'into_stock' => false],
        ],
        ...$overrides,
    ];
}

function recordPurchase(array $overrides = []): Purchase
{
    test()->post('/purchases', purchasePayload($overrides))->assertSessionHasNoErrors();

    return Purchase::query()->latest('id')->firstOrFail();
}

/** @return array<string, mixed> the saved purchase as the form sends it back */
function purchaseUpdate(Purchase $purchase, array $overrides = []): array
{
    $purchase->refresh();

    return [
        'version' => $purchase->version,
        'supplier_id' => $purchase->supplier_id,
        'project_id' => $purchase->project_id,
        'tax_mode' => $purchase->tax_mode->value,
        'order_date' => $purchase->order_date->toDateString(),
        'requested_delivery_date' => $purchase->requested_delivery_date?->toDateString(),
        'delivery_address' => $purchase->delivery_address,
        'po_title' => $purchase->po_title,
        'notes' => $purchase->notes,
        'lines' => $purchase->lines()->get()->map(fn (PurchaseLine $l) => [
            'product_id' => $l->product_id, 'project_item_id' => $l->project_item_id, 'name' => $l->name,
            'specification' => $l->specification, 'quantity' => (string) $l->quantity, 'unit' => $l->unit,
            'unit_price' => $l->unit_price, 'into_stock' => $l->into_stock,
        ])->all(),
        ...$overrides,
    ];
}

function createPurchaseOrder(Purchase $purchase): Document
{
    test()->post("/purchases/{$purchase->id}/po", ['client_uuid' => (string) Str::uuid()])->assertRedirect();

    return Document::query()->where('source_type', 'purchase')->where('source_id', $purchase->id)->latest('id')->firstOrFail();
}

function finalizePurchaseOrder(Document $document): TestResponse
{
    return test()->postJson("/documents/{$document->id}/finalize", ['version' => $document->fresh()->version, 'client_uuid' => (string) Str::uuid()]);
}

function purchaseProject(Company $company): Project
{
    $client = Client::factory()->create(['name' => 'Dinas Contoh Kota', 'address' => 'Jl. Klien No. 2', 'city' => 'Yogyakarta']);

    return Project::factory()->for($company)->for($client)->withItems([['Kertas A4 80 g', '20', 58_000], ['Jasa Pasang', '1', 250_000]])
        ->create(['title' => 'Pengadaan ATK Contoh']);
}

// ─── T-PUR-01 ────────────────────────────────────────────────────────────────────────────────────────────────────────

test('a purchase without a project is recorded as Draf with its lines, totals and activity; a repeated client_uuid returns it', function () {
    $payload = purchasePayload(['tax_mode' => 'exclusive']);
    $this->post('/purchases', $payload)->assertRedirect()->assertSessionHasNoErrors();
    $purchase = Purchase::query()->sole();

    expect($purchase->status)->toBe('draft')->and($purchase->project_id)->toBeNull()
        ->and($purchase->company_id)->toBe($this->company->id)
        ->and($purchase->po_title)->toBe('Surat Pesanan');
    $lines = $purchase->lines()->get();
    expect($lines)->toHaveCount(2)
        ->and($lines[0]->amount)->toBe(520_000)
        ->and($lines[0]->into_stock)->toBeTrue()
        // 1.5 × 30.001 = 45.001,5 → round half up (BR-14).
        ->and($lines[1]->amount)->toBe(45_002)
        ->and($lines[1]->into_stock)->toBeFalse();
    // The company factory is PKP at 11 % with DPP factor 1 unless set otherwise; the totals follow the tax mode.
    $tax = $this->company->taxOn('2026-06-09');
    $expected = TaxCalculator::compute(565_002, TaxMode::Exclusive, $tax);
    expect($purchase->subtotal)->toBe(565_002)->and($purchase->total)->toBe($expected->total)->and($purchase->ppn)->toBe($expected->ppn);
    expect(ActivityLog::query()->where('action', 'A-PUR-01')->where('subject_id', $purchase->id)->exists())->toBeTrue();

    $this->post('/purchases', $payload)->assertRedirect("/purchases/{$purchase->id}");
    expect(Purchase::query()->count())->toBe(1);
    $this->postJson('/purchases', [...$payload, 'supplier_id' => Supplier::factory()->create()->id])->assertStatus(409);
})->group('T-PUR-01');

test('the purchase form validates scope, supplier, project company, items, dates and Masuk stok', function () {
    $other = buyingCompany('C002');
    $admin = User::factory()->admin([$this->company])->create();
    $this->actingAs($admin);

    // A company outside the user's scope is refused.
    $this->post('/purchases', purchasePayload(['company_id' => $other->id]))->assertSessionHasErrors('company_id');

    $inactive = Supplier::factory()->create(['is_active' => false]);
    $foreignProject = purchaseProject($other);
    $project = purchaseProject($this->company);
    $foreignItem = $foreignProject->items()->first();
    $this->post('/purchases', purchasePayload([
        'supplier_id' => $inactive->id,
        'project_id' => $foreignProject->id,
        'order_date' => '2026-06-11',
    ]))->assertSessionHasErrors(['supplier_id', 'project_id', 'order_date']);

    $this->post('/purchases', purchasePayload([
        'requested_delivery_date' => '2026-06-01',
        'project_id' => $project->id,
        'lines' => [
            // Masuk stok needs a product with Lacak stok.
            ['product_id' => null, 'name' => 'Teks bebas', 'quantity' => '1', 'unit' => 'pcs', 'unit_price' => 1000, 'into_stock' => true],
            ['product_id' => $this->untracked->id, 'name' => 'Map Plastik', 'quantity' => '1', 'unit' => 'pcs', 'unit_price' => 1000, 'into_stock' => true],
            // A project item must belong to the purchase's project.
            ['product_id' => null, 'project_item_id' => $foreignItem->id, 'name' => 'Asing', 'quantity' => '1', 'unit' => 'pcs', 'unit_price' => 1, 'into_stock' => false],
            ['product_id' => null, 'name' => 'Nol', 'quantity' => '0', 'unit' => 'pcs', 'unit_price' => 1, 'into_stock' => false],
        ],
    ]))->assertSessionHasErrors([
        'requested_delivery_date', 'lines.0.into_stock', 'lines.1.into_stock', 'lines.2.project_item_id', 'lines.3.quantity',
    ]);
    $this->post('/purchases', purchasePayload(['lines' => [
        ['product_id' => null, 'name' => 'Negatif', 'quantity' => '1', 'unit' => 'pcs', 'unit_price' => -1, 'into_stock' => false],
    ]]))->assertSessionHasErrors('lines.0.unit_price');
    expect(Purchase::query()->count())->toBe(0);

    // The database refuses the same mistakes on its own.
    $purchase = recordPurchase();
    expect(rejectedStatement(fn () => DB::table('purchase_lines')->insert([
        'purchase_id' => $purchase->id, 'position' => 9, 'name' => 'X', 'quantity' => 1, 'unit' => 'pcs', 'unit_price' => 1, 'into_stock' => true,
    ])))->toThrow(QueryException::class);
    expect(rejectedStatement(fn () => DB::table('purchase_lines')->insert([
        'purchase_id' => $purchase->id, 'position' => 9, 'project_item_id' => $foreignItem->id, 'name' => 'X', 'quantity' => 1, 'unit' => 'pcs', 'unit_price' => 1,
    ])))->toThrow(QueryException::class);
    expect(rejectedStatement(fn () => DB::table('purchases')->where('id', $purchase->id)->update(['project_id' => $foreignProject->id])))->toThrow(QueryException::class);
})->group('T-PUR-01');

/** Runs a statement expected to fail inside a savepoint, so the test transaction stays usable. */
function rejectedStatement(Closure $statement): Closure
{
    return fn () => DB::transaction($statement);
}

test('from a project the form prefills its items, Masuk stok follows Lacak stok, and lines link to the project items', function () {
    $project = purchaseProject($this->company);
    $item = $project->items()->orderBy('position')->first();
    $item->forceFill(['product_id' => $this->tracked->id])->save();

    $this->get("/purchases/create?project={$project->id}")->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('purchases/show')
            ->where('prefill.project_id', $project->id)
            ->where('prefill.company_id', $this->company->id)
            ->has('prefill.lines', 2)
            ->where('prefill.lines.0.project_item_id', $item->id)
            ->where('prefill.lines.0.into_stock', true)
            ->where('prefill.lines.0.quantity', '20.000')
            ->where('prefill.lines.1.into_stock', false)
            ->has('projectItems', 2));

    $purchase = recordPurchase(['project_id' => $project->id, 'lines' => [
        ['product_id' => $this->tracked->id, 'project_item_id' => $item->id, 'name' => $item->name, 'quantity' => '20', 'unit' => 'rim', 'unit_price' => 52_000, 'into_stock' => false],
    ]]);
    expect($purchase->project_id)->toBe($project->id)->and($purchase->lines()->value('project_item_id'))->toBe($item->id);

    // S-29 Biaya & Pembelian lists it, with the lines bought straight for the project.
    $this->get("/projects/{$project->id}/costs")->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('stage', 'costs')
            ->has('costs.purchases', 1)
            ->where('costs.purchases.0.id', $purchase->id)
            ->where('costs.summary.direct_lines_total', 1_040_000)
            ->where('links.1.key', 'costs'));
})->group('T-PUR-01');

test('Tandai dipesan needs a Draf purchase with lines; saving lines bumps the version and conflicts are 409', function () {
    $empty = recordPurchase(['lines' => []]);
    $this->post("/purchases/{$empty->id}/ordered")->assertSessionHasErrors(['purchase' => 'Isi barang pembelian terlebih dahulu.']);

    $purchase = recordPurchase();
    $stale = purchaseUpdate($purchase);
    $this->patch("/purchases/{$purchase->id}", purchaseUpdate($purchase, ['notes' => 'Catatan baru']))->assertSessionHasNoErrors();
    $this->patchJson("/purchases/{$purchase->id}", $stale)->assertStatus(409);

    $this->post("/purchases/{$purchase->id}/ordered")->assertRedirect("/purchases/{$purchase->id}");
    expect($purchase->fresh()->status)->toBe('ordered');
    $this->post("/purchases/{$purchase->id}/ordered")->assertSessionHasErrors('purchase');

    // Dipesan with nothing received: lines still change (A-PUR-02).
    $this->patch("/purchases/{$purchase->id}", purchaseUpdate($purchase, ['lines' => [
        ['product_id' => null, 'name' => 'Ganti', 'quantity' => '2', 'unit' => 'pcs', 'unit_price' => 7_000, 'into_stock' => false],
    ]]))->assertSessionHasNoErrors();
    expect($purchase->fresh()->total)->toBe(14_000);
})->group('T-PUR-01');

test('the PO draft, its readiness, finalize marking the purchase Dipesan, and the drift badge after a change', function () {
    $noAddress = Supplier::factory()->create(['name' => 'UD Grosir Contoh', 'address' => null]);
    $purchase = recordPurchase(['supplier_id' => $noAddress->id]);
    $po = createPurchaseOrder($purchase);
    expect($po->type)->toBe('PO')->and($po->project_id)->toBeNull()->and($po->source_type)->toBe('purchase')
        ->and($po->status)->toBe('draft');
    // A second request opens the same draft.
    expect(createPurchaseOrder($purchase)->id)->toBe($po->id);

    $this->get("/documents/{$po->id}")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('document.title', 'Surat Pesanan')
        ->where('back.href', "/purchases/{$purchase->id}")
        ->where('readiness.ready', false)
        ->where('availability.A-DOC-06.enabled', false));
    finalizePurchaseOrder($po)->assertStatus(422);

    $this->patch("/purchases/{$purchase->id}", purchaseUpdate($purchase, ['supplier_id' => $this->supplier->id]))->assertSessionHasNoErrors();
    finalizePurchaseOrder($po)->assertOk();
    $po->refresh();
    expect($po->status)->toBe('final')->and($po->number)->toBe('LJ/C001/PO/2026/'.str_pad((string) $po->sequence, 6, '0', STR_PAD_LEFT));
    expect($purchase->fresh()->status)->toBe('ordered');
    expect(ActivityLog::query()->where('action', 'A-PUR-03')->where('subject_id', $purchase->id)->exists())->toBeTrue();

    $text = preg_replace('/\s+/u', ' ', (new Parser)->parseContent(Storage::disk('local')->get($po->pdf_path))->getText());
    expect($text)->toContain('SURAT PESANAN')->toContain('CV Pemasok Contoh')->toContain('Jl. Pemasok No. 5')
        ->toContain('Kertas A4 80 g')->toContain($po->number)
        ->not->toContain('Catatan internal contoh');

    $this->get("/purchases/{$purchase->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('po.id', $po->id)->where('po.status', 'final')->where('po.drift', false)
        ->where('availability.A-PUR-11.visible', false));

    // Internal notes and the status are not printed; a price is.
    $this->patch("/purchases/{$purchase->id}", purchaseUpdate($purchase, ['notes' => 'Catatan lain']))->assertSessionHasNoErrors();
    $this->get("/purchases/{$purchase->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('po.drift', false));
    $update = purchaseUpdate($purchase);
    $update['lines'][0]['unit_price'] = 53_000;
    $this->patch("/purchases/{$purchase->id}", $update)->assertSessionHasNoErrors();
    $this->get("/purchases/{$purchase->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('po.drift', true));

    // Once a PO number is issued, the project no longer changes.
    $project = purchaseProject($this->company);
    $this->patch("/purchases/{$purchase->id}", purchaseUpdate($purchase, ['project_id' => $project->id]))
        ->assertSessionHasErrors(['project_id' => __('purchases.project_locked')]);
})->group('T-PUR-01', 'T-DOC-06');

test('a project PO carries the project; its draft follows a project change before it is final', function () {
    $project = purchaseProject($this->company);
    $purchase = recordPurchase();
    $po = createPurchaseOrder($purchase);
    expect($po->project_id)->toBeNull();

    $this->patch("/purchases/{$purchase->id}", purchaseUpdate($purchase, ['project_id' => $project->id]))->assertSessionHasNoErrors();
    expect($po->fresh()->project_id)->toBe($project->id);
    finalizePurchaseOrder($po)->assertOk();
    $text = (new Parser)->parseContent(Storage::disk('local')->get($po->fresh()->pdf_path))->getText();
    expect(preg_replace('/\s+/u', ' ', $text))->toContain($project->number);
})->group('T-PUR-01');

test('purchase prices are absent without purchases.manage (VR-03)', function () {
    $project = purchaseProject($this->company);
    $purchase = recordPurchase(['project_id' => $project->id]);
    $po = createPurchaseOrder($purchase);
    finalizePurchaseOrder($po)->assertOk();

    $admin = User::factory()->admin([$this->company])->create(['can_purchases' => false]);
    $this->actingAs($admin);
    $this->get('/purchases')->assertForbidden();
    $this->get("/purchases/{$purchase->id}")->assertForbidden();
    $this->get("/projects/{$project->id}/costs")->assertForbidden();
    // The PO prints purchase prices: it is not visible either.
    $this->get("/documents/{$po->id}")->assertNotFound();
    $this->get("/documents/{$po->id}/download")->assertNotFound();
    $this->get("/projects/{$project->id}/items")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('canSeePurchasePrices', false)->has('links', 2)->where('links.0.key', 'documents')->where('links.1.key', 'activity'));
    $lookup = $this->getJson('/products/lookup?q=Kertas')->assertOk()->json('results.0');
    expect($lookup)->not->toHaveKey('last_purchase_price');

    $this->actingAs($this->owner);
    expect($this->getJson('/products/lookup?q=Kertas')->json('results.0.last_purchase_price'))->toBe(52_000);
})->group('T-PUR-01');

test('JOGJA-DEF-006 Riwayat keeps the purchase entries but never their amounts without purchases.manage (VR-03)', function () {
    $project = purchaseProject($this->company);
    $purchase = recordPurchase(['project_id' => $project->id]);
    $first = (int) $purchase->fresh()->total;
    $update = purchaseUpdate($purchase);
    $update['lines'][0]['unit_price'] = 61_000;
    $this->patch("/purchases/{$purchase->id}", $update)->assertSessionHasNoErrors();
    $second = (int) $purchase->fresh()->total;
    finalizePurchaseOrder(createPurchaseOrder($purchase))->assertOk();
    $rupiah = fn (int $v): string => 'Rp '.number_format($v, 0, ',', '.');
    $sensitive = ['A-PUR-01', 'A-PUR-02', 'A-DOC-06'];
    $riwayat = function (User $viewer) use ($project): array {
        $this->actingAs($viewer);

        return $this->get("/projects/{$project->id}/activity")->assertOk()->viewData('page')['props']['activity']['data'];
    };

    $blind = User::factory()->admin([$this->company])->create(['can_purchases' => false]);
    $entries = collect($riwayat($blind));
    // Who, when and what stay visible; the amounts of the purchase and its PO do not.
    expect($entries->pluck('action')->all())->toContain(...$sensitive);
    foreach ($entries->whereIn('action', $sensitive) as $entry) {
        expect($entry['user_name'])->toBe($this->owner->name)
            ->and(array_intersect(array_column($entry['changes'], 'key'), ['total', 'subtotal', 'unit_price', 'amount', 'cash', 'write_off']))->toBe([]);
    }
    $json = json_encode($entries->all(), JSON_UNESCAPED_UNICODE);
    expect($json)->not->toContain($rupiah($first))->not->toContain($rupiah($second));

    foreach ([$this->owner, User::factory()->admin([$this->company])->create(['can_purchases' => true])] as $viewer) {
        $seen = json_encode($riwayat($viewer), JSON_UNESCAPED_UNICODE);
        expect($seen)->toContain($rupiah($first))->toContain($rupiah($second));
    }
})->group('T-PUR-01');

test('a purchase of another company is a 404', function () {
    $other = buyingCompany('C002');
    $purchase = recordPurchase(['company_id' => $other->id]);
    $admin = User::factory()->admin([$this->company])->create();
    $this->actingAs($admin);

    $this->get("/purchases/{$purchase->id}")->assertNotFound();
    $this->post("/purchases/{$purchase->id}/cancel", ['reason' => 'Alasan pembatalan contoh'])->assertNotFound();
    $this->get('/purchases')->assertInertia(fn (AssertableInertia $page) => $page->has('purchases.data', 0));
})->group('T-PUR-01');

// ─── T-PUR-02 ────────────────────────────────────────────────────────────────────────────────────────────────────────

test('cancelling needs a reason, voids the final PO with the same reason and removes the purchase from costs', function () {
    $project = purchaseProject($this->company);
    $purchase = recordPurchase(['project_id' => $project->id]);
    $po = createPurchaseOrder($purchase);
    finalizePurchaseOrder($po)->assertOk();
    $po->refresh();

    $this->post("/purchases/{$purchase->id}/cancel", ['reason' => 'pendek'])->assertSessionHasErrors('reason');
    $this->post("/purchases/{$purchase->id}/cancel", ['reason' => '          '])->assertSessionHasErrors('reason');
    expect($purchase->fresh()->status)->toBe('ordered');

    $reason = 'Supplier tidak sanggup memenuhi pesanan';
    $this->post("/purchases/{$purchase->id}/cancel", ['reason' => $reason])->assertRedirect("/purchases/{$purchase->id}");
    $purchase->refresh();
    expect($purchase->status)->toBe('cancelled')->and($purchase->cancel_reason)->toBe($reason)->and($purchase->cancelled_at)->not->toBeNull();
    $po->refresh();
    expect($po->status)->toBe('void')->and($po->void_reason)->toBe($reason);
    expect(DB::table('document_issues')->where('document_id', $po->id)->where('event', 'voided')->value('reason'))->toBe($reason);
    expect(ActivityLog::query()->where('action', 'A-PUR-07')->where('subject_id', $purchase->id)->value('reason'))->toBe($reason);

    $this->get("/projects/{$project->id}/costs")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('costs.summary.purchases_total', 0)->where('costs.summary.direct_lines_total', 0)
        ->where('costs.purchases.0.status', 'cancelled'));
    $this->get("/purchases/{$purchase->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('availability.A-PUR-07.visible', false)->where('availability.A-PUR-11.visible', false)
        ->where('linesEditable', false)->where('po.status', 'void'));

    // A second cancel is refused; only the internal notes still change.
    $this->post("/purchases/{$purchase->id}/cancel", ['reason' => $reason])->assertSessionHasErrors('reason');
    $this->patch("/purchases/{$purchase->id}", purchaseUpdate($purchase, ['notes' => 'Dibatalkan, cari supplier lain', 'lines' => []]))->assertSessionHasNoErrors();
    expect($purchase->fresh()->notes)->toBe('Dibatalkan, cari supplier lain')->and($purchase->lines()->count())->toBe(2);
    $this->post("/purchases/{$purchase->id}/po", ['client_uuid' => (string) Str::uuid()])->assertSessionHasErrors('purchase');
})->group('T-PUR-02');

test('cancelling a Draf purchase deletes its unnumbered PO draft and an open revision draft', function () {
    $purchase = recordPurchase();
    $draft = createPurchaseOrder($purchase);
    $this->post("/purchases/{$purchase->id}/cancel", ['reason' => 'Tidak jadi dibeli bulan ini'])->assertRedirect();
    expect(Document::query()->whereKey($draft->id)->exists())->toBeFalse()
        ->and(DB::table('document_issues')->count())->toBe(0);

    $second = recordPurchase();
    $po = createPurchaseOrder($second);
    finalizePurchaseOrder($po)->assertOk();
    $this->post("/documents/{$po->id}/revise", ['reason' => 'Ubah tanggal kirim', 'client_uuid' => (string) Str::uuid()])->assertRedirect();
    $revision = Document::query()->where('lineage_id', $po->fresh()->lineage_id)->where('status', 'draft')->sole();
    $this->post("/purchases/{$second->id}/cancel", ['reason' => 'Harga berubah, pesan ulang'])->assertRedirect();
    expect(Document::query()->whereKey($revision->id)->exists())->toBeFalse()->and($po->fresh()->status)->toBe('void');
})->group('T-PUR-02');

test('voiding only the PO keeps the purchase; a new PO can then be made', function () {
    $purchase = recordPurchase();
    $po = createPurchaseOrder($purchase);
    finalizePurchaseOrder($po)->assertOk();
    $this->post("/documents/{$po->id}/void", ['reason' => 'Nomor PO salah cetak'])->assertRedirect();
    expect($purchase->fresh()->status)->toBe('ordered');
    $this->get("/purchases/{$purchase->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('po.status', 'void')->where('availability.A-PUR-11.visible', true));
    $next = createPurchaseOrder($purchase);
    expect($next->id)->not->toBe($po->id)->and($next->status)->toBe('draft');
})->group('T-PUR-02');

test('DEF-009: a project whose purchase is ordered stays with its company; a draft purchase moves along', function () {
    $other = buyingCompany('C002');
    $project = purchaseProject($this->company);
    $purchase = recordPurchase(['project_id' => $project->id]);
    $move = fn (Company $to) => $this->patch("/projects/{$project->id}", ['company_id' => $to->id, 'client_id' => $project->client_id,
        'title' => $project->title, 'channel' => 'reguler', 'version' => $project->fresh()->version]);

    $move($other)->assertSessionHasNoErrors();
    expect($purchase->fresh()->company_id)->toBe($other->id);
    $move($this->company)->assertSessionHasNoErrors();

    $this->post("/purchases/{$purchase->id}/ordered")->assertRedirect();
    $move($other)->assertSessionHasErrors(['company_id' => __('actions.A-PRJ-03.disabled_reason')]);
    expect($project->fresh()->company_id)->toBe($this->company->id)->and($purchase->fresh()->company_id)->toBe($this->company->id);
    $this->get("/projects/{$project->id}")->assertInertia(fn ($page) => $page->where('project.company_locked', true));
})->group('T-PRJ-02');
