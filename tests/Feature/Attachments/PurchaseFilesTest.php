<?php

use App\Domain\Documents\PackCompleteness;
use App\Models\ActivityLog;
use App\Models\Attachment;
use App\Models\Project;
use App\Models\ProjectCostEntry;
use App\Models\Purchase;
use App\Models\PurchasePayment;
use App\Models\Supplier;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\BillingActions;
use Tests\Support\DeliveryScenario;

/*
 * VR-03 on files: the proof of a supplier payment (A-PUR-05) or of a project cost (A-PUR-08) is a project upload that needs
 * `purchases.manage` everywhere it can be read (T-ATT-01, T-PUR-03, T-AUD-01) and never belongs to the client's package,
 * whoever downloads it (T-DOC-04). Uploads of the client and the proof of a client payment stay as they were.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make();
    $this->project = $this->s->project;
    $this->buyer = User::factory()->admin([$this->s->company])->create();
    $this->limited = User::factory()->admin([$this->s->company])->create(['can_purchases' => false]);
    $this->actingAs($this->s->owner);
});

function purchaseFilesPdf(string $label): UploadedFile
{
    return UploadedFile::fake()->createWithContent($label.'.pdf', "%PDF-1.4\n%{$label}\n%%EOF\n");
}

function supplierProof(string $label = 'Bukti supplier'): Attachment
{
    $supplier = Supplier::factory()->create(['name' => 'CV Pemasok Contoh', 'address' => 'Jl. Pemasok No. 5', 'city' => 'Sleman']);
    test()->post('/purchases', [
        'company_id' => test()->s->company->id, 'client_uuid' => (string) Str::uuid(), 'supplier_id' => $supplier->id,
        'project_id' => test()->project->id, 'tax_mode' => 'none', 'order_date' => '2026-06-09',
        'requested_delivery_date' => null, 'delivery_address' => null, 'po_title' => 'Purchase Order', 'notes' => null,
        'lines' => [['product_id' => null, 'project_item_id' => null, 'name' => 'Kabel', 'specification' => null, 'quantity' => '1',
            'unit' => 'roll', 'unit_price' => 500_000, 'into_stock' => false]],
    ])->assertSessionHasNoErrors();
    test()->post('/purchases/'.Purchase::query()->latest('id')->value('id').'/payments', [
        'client_uuid' => (string) Str::uuid(), 'paid_date' => '2026-06-10', 'amount' => 650_000, 'method' => 'transfer',
        'reference' => 'TRF-9', 'overpayment_confirmed' => true, 'proof' => purchaseFilesPdf($label),
    ])->assertSessionHasNoErrors();

    return Attachment::query()->findOrFail(PurchasePayment::query()->latest('id')->value('proof_attachment_id'));
}

function costProof(string $label = 'Nota biaya'): Attachment
{
    test()->post('/projects/'.test()->project->id.'/costs', [
        'client_uuid' => (string) Str::uuid(), 'cost_date' => '2026-06-10', 'category' => 'perjalanan',
        'description' => 'Bensin survei lokasi', 'amount' => 75_000, 'proof' => purchaseFilesPdf($label),
    ])->assertSessionHasNoErrors();

    return Attachment::query()->findOrFail(ProjectCostEntry::query()->latest('id')->value('proof_attachment_id'));
}

function clientUpload(string $kind, string $label): Attachment
{
    test()->post('/projects/'.test()->project->id.'/attachments', ['kind' => $kind, 'file' => purchaseFilesPdf($label)])->assertSessionHasNoErrors();

    return Attachment::query()->latest('id')->firstOrFail();
}

/** The proof of a payment the client made: a legitimate client document of the same kind as a supplier proof. */
function clientPaymentProof(string $label = 'Transfer klien'): Attachment
{
    BillingActions::prepare(test()->s);
    $invoice = BillingActions::final(['kind' => 'full']);
    BillingActions::mark($invoice, ['billed_date' => '2026-06-10', 'due_date' => '2026-07-10'])->assertSessionHasNoErrors();
    BillingActions::pay($invoice, ['proof' => purchaseFilesPdf($label)])->assertSessionHasNoErrors();

    return Attachment::query()->findOrFail(BillingActions::lastPayment()->proof_attachment_id);
}

/** @return list<int> The uploads the signed-in user sees on S-24 (Pesanan) or S-28 (Dokumen proyek). */
function listedUploads(string $stage): array
{
    $props = test()->get('/projects/'.test()->project->id.'/'.$stage)->assertOk()->viewData('page')['props'];
    $uploads = $stage === 'order' ? $props['uploads'] : $props['documents']['uploads'];

    return array_column($uploads['attachments'], 'id');
}

/** @param  list<string>  $uploads */
function requireUploads(array $uploads): void
{
    test()->put('/projects/'.test()->project->id.'/document-pack', ['types' => ['PNW'], 'uploads' => $uploads, 'preset' => 'umum'])->assertSessionHasNoErrors();
}

/** @return list<string> */
function packageNames(): array
{
    $path = test()->get('/projects/'.test()->project->id.'/documents/zip')->assertOk()->baseResponse->getFile()->getPathname();
    $zip = new ZipArchive;
    expect($zip->open($path))->toBeTrue();
    $names = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $names[] = (string) $zip->getNameIndex($i);
    }
    $zip->close();
    @unlink($path);

    return $names;
}

// ─── Reading and deleting ────────────────────────────────────────────────────────────────────────────────────────────

test('VR-03 the file of a supplier payment or a project cost is a 404 without purchases.manage, for viewing and deleting', function () {
    $files = [supplierProof(), costProof()];

    $this->actingAs($this->limited);
    foreach ($files as $file) {
        $this->get("/attachments/{$file->id}")->assertNotFound();
        $this->delete("/attachments/{$file->id}")->assertNotFound();
        expect($file->fresh())->not->toBeNull();
        Storage::disk('local')->assertExists($file->path);
    }

    foreach ([$this->buyer, $this->s->owner] as $user) {
        $this->actingAs($user);
        foreach ($files as $file) {
            expect($this->get("/attachments/{$file->id}")->assertOk()->streamedContent())->toContain('%PDF-1.4');
        }
    }

    // The company scope still comes first.
    $this->actingAs(User::factory()->admin()->create());
    foreach ($files as $file) {
        $this->get("/attachments/{$file->id}")->assertNotFound();
    }
})->group('T-ATT-01', 'T-PUR-03');

test('VR-03 the file of a deleted cost and of a voided supplier payment stays limited to purchases.manage', function () {
    $supplier = supplierProof();
    $cost = costProof();
    $this->post('/purchase-payments/'.PurchasePayment::query()->value('id').'/void', ['reason' => 'Salah catat jumlah'])->assertSessionHasNoErrors();
    $this->delete('/project-costs/'.ProjectCostEntry::query()->value('id'))->assertSessionHasNoErrors();
    expect(ProjectCostEntry::query()->count())->toBe(0)->and($cost->fresh())->not->toBeNull();

    $this->actingAs($this->limited);
    foreach ([$supplier, $cost] as $file) {
        $this->get("/attachments/{$file->id}")->assertNotFound();
        $this->delete("/attachments/{$file->id}")->assertNotFound();
    }
    expect(listedUploads('order'))->toBe([])->and(listedUploads('documents'))->toBe([]);

    $this->actingAs($this->buyer);
    $this->get("/attachments/{$cost->id}")->assertOk();
    expect(listedUploads('documents'))->toEqualCanonicalizing([$supplier->id, $cost->id]);
})->group('T-ATT-01', 'T-PUR-03');

test('VR-03 records that existed before the rule are covered without any change to them', function () {
    // Rows as the released version wrote them, straight into the tables.
    $row = fn (string $kind, array $extra = []) => (int) DB::table('attachments')->insertGetId([
        'company_id' => $this->s->company->id, 'project_id' => $this->project->id, 'kind' => $kind, 'original_name' => 'lama.pdf',
        'path' => 'projects/'.$this->project->id.'/files/'.Str::lower((string) Str::ulid()).'.pdf', 'mime' => 'application/pdf', 'size_bytes' => 9,
        'sha256' => hash('sha256', '%PDF-1.4'."\n"), 'uploaded_by' => $this->s->owner->id, 'created_at' => '2026-05-01 03:00:00+00', ...$extra,
    ]);
    $linked = $row('lainnya', ['reference_date' => '2026-05-01']);
    DB::table('project_costs')->insert([
        'company_id' => $this->s->company->id, 'project_id' => $this->project->id, 'cost_date' => '2026-05-01', 'category' => 'perjalanan',
        'description' => 'Biaya lama', 'amount' => 10_000, 'proof_attachment_id' => $linked, 'client_uuid' => (string) Str::uuid(),
        'created_by' => $this->s->owner->id, 'created_at' => '2026-05-01 03:00:00+00',
    ]);
    $orphan = $row('lainnya', ['reference_date' => '2026-05-02']);
    $ordinary = $row('lainnya');
    $order = $row('pesanan_klien', ['reference_number' => 'SPK-1', 'reference_date' => '2026-05-01']);
    $transfer = $row('bukti_transfer', ['reference_number' => 'TRF-1', 'reference_date' => '2026-05-01']);
    foreach (Attachment::query()->pluck('path') as $path) {
        Storage::disk('local')->put($path, "%PDF-1.4\n");
    }
    $before = DB::table('attachments')->orderBy('id')->get()->toJson();

    $this->actingAs($this->limited);
    expect(listedUploads('documents'))->toEqualCanonicalizing([$ordinary, $order, $transfer]);
    foreach ([$linked, $orphan] as $id) {
        $this->get("/attachments/{$id}")->assertNotFound();
    }
    foreach ([$ordinary, $order, $transfer] as $id) {
        $this->get("/attachments/{$id}")->assertOk();
    }
    expect(DB::table('attachments')->orderBy('id')->get()->toJson())->toBe($before);
})->group('T-ATT-01');

test('VR-03 the upload lists leave those files out without purchases.manage and mark them for who may see them', function () {
    $supplier = supplierProof();
    $cost = costProof();
    $client = clientUpload('pesanan_klien', 'SPK klien');
    $other = clientUpload('lainnya', 'Catatan rapat');
    $payment = clientPaymentProof();

    $this->actingAs($this->limited);
    foreach (['order', 'documents'] as $stage) {
        expect(listedUploads($stage))->toBe([$payment->id, $other->id, $client->id]);
        $this->get("/projects/{$this->project->id}/{$stage}")->assertDontSee('Bukti supplier')->assertDontSee('Nota biaya')->assertDontSee('TRF-9');
    }
    foreach ([$client, $other, $payment] as $file) {
        $this->get("/attachments/{$file->id}")->assertOk();
    }

    foreach ([$this->buyer, $this->s->owner] as $user) {
        $this->actingAs($user);
        $items = collect($this->get("/projects/{$this->project->id}/documents")->viewData('page')['props']['documents']['uploads']['attachments'])->pluck('internal', 'id');
        expect($items->all())->toEqual([$payment->id => false, $other->id => false, $client->id => false, $cost->id => true, $supplier->id => true])
            ->and(listedUploads('order'))->toHaveCount(5);
    }
})->group('T-ATT-01', 'T-PUR-01');

test('A-DOC-14 keeps a number and date only for the client document kinds, so an ordinary upload stays visible', function () {
    $this->actingAs($this->limited);
    $this->post("/projects/{$this->project->id}/attachments", [
        'kind' => 'lainnya', 'file' => purchaseFilesPdf('Catatan'), 'reference_number' => 'X-1', 'reference_date' => '2026-06-01',
    ])->assertSessionHasNoErrors();
    $file = Attachment::query()->sole();
    expect($file->reference_number)->toBeNull()->and($file->reference_date)->toBeNull()->and(listedUploads('documents'))->toBe([$file->id]);
    $this->get("/attachments/{$file->id}")->assertOk();
    $this->delete("/attachments/{$file->id}")->assertSessionHasNoErrors();
    expect(Attachment::query()->count())->toBe(0);
})->group('T-ATT-01');

// ─── The client's package ────────────────────────────────────────────────────────────────────────────────────────────

test('VR-03 the ZIP never holds a supplier payment or cost file, also for the owner; client files stay in it', function () {
    supplierProof();
    costProof();
    $this->delete('/project-costs/'.ProjectCostEntry::query()->value('id'))->assertSessionHasNoErrors();
    costProof('Nota kedua');
    clientUpload('pesanan_klien', 'SPK klien');
    clientUpload('lainnya', 'Catatan rapat');
    clientUpload('bukti_transfer', 'Rekening koran klien');
    clientPaymentProof();
    requireUploads(['pesanan_klien', 'bukti_transfer', 'lainnya']);

    foreach ([$this->s->owner, $this->buyer, $this->limited] as $user) {
        $this->actingAs($user);
        $uploads = array_values(array_filter(packageNames(), fn (string $n) => str_starts_with($n, 'Unggahan/')));
        expect($uploads)->toEqualCanonicalizing([
            'Unggahan/Pesanan klien - SPK klien.pdf',
            'Unggahan/Dokumen lain - Catatan rapat.pdf',
            'Unggahan/Bukti transfer - rekening koran - Rekening koran klien.pdf',
            'Unggahan/Bukti transfer - rekening koran - Transfer klien.pdf',
        ]);
    }
})->group('T-DOC-04');

test('VR-03 a supplier payment or cost file neither counts for the pack nor completes it', function () {
    supplierProof();
    costProof();
    requireUploads(['bukti_transfer', 'lainnya']);
    $required = fn (): array => collect($this->get("/projects/{$this->project->id}/documents")->viewData('page')['props']['documents']['uploads']['required'])->pluck('count', 'kind')->all();
    $missing = fn (): array => array_values(array_intersect(
        array_column(PackCompleteness::missing(Project::query()->findOrFail($this->project->id)), 'label'), ['Bukti transfer / rekening koran', 'Dokumen lain']));

    expect($required())->toBe(['bukti_transfer' => 0, 'lainnya' => 0])->and($missing())->toHaveCount(2);

    clientUpload('bukti_transfer', 'Rekening koran klien');
    expect($required())->toBe(['bukti_transfer' => 1, 'lainnya' => 0])->and($missing())->toBe(['Dokumen lain']);
    clientUpload('lainnya', 'Catatan rapat');
    expect($required())->toBe(['bukti_transfer' => 1, 'lainnya' => 1])->and($missing())->toBe([]);
})->group('T-DOC-04');

// ─── Riwayat ─────────────────────────────────────────────────────────────────────────────────────────────────────────

test('VR-03 the project history keeps the entries of those files without their name and hash, and without the overpaid amount', function () {
    $supplier = supplierProof();
    $cost = costProof();
    $client = clientUpload('pesanan_klien', 'SPK klien');
    $this->delete('/project-costs/'.ProjectCostEntry::query()->value('id'))->assertSessionHasNoErrors();
    $this->delete("/attachments/{$cost->id}")->assertSessionHasNoErrors();
    $history = fn (): array => $this->get("/projects/{$this->project->id}/activity")->assertOk()->viewData('page')['props'];
    $stored = ActivityLog::query()->count();

    $this->actingAs($this->limited);
    $text = json_encode($history(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    foreach (['Bukti supplier', 'Nota biaya', $supplier->sha256, $cost->sha256, '150.000', '150000', '650.000', '75.000'] as $secret) {
        expect($text)->not->toContain($secret);
    }
    // The entries themselves stay, and so does the name of the client's file.
    expect(substr_count($text, '"action":"A-DOC-14"'))->toBe(3)->and(substr_count($text, '"action":"A-DOC-16"'))->toBe(1)
        ->and(substr_count($text, '"action":"A-PUR-05"'))->toBe(1)->and($text)->toContain('SPK klien.pdf')->toContain($client->sha256);

    $this->actingAs($this->buyer);
    $text = json_encode($history(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    expect($text)->toContain('Bukti supplier.pdf')->toContain('Nota biaya.pdf')->toContain('Rp 150.000')
        ->and(ActivityLog::query()->count())->toBe($stored);
})->group('T-AUD-01', 'T-PUR-01');
