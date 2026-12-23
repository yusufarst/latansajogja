<?php

use App\Domain\Dashboard\WorkQueue;
use App\Models\Client;
use App\Models\Company;
use App\Models\Product;
use App\Models\Project;
use App\Models\ProjectItem;
use App\Models\Purchase;
use App\Models\StockRecord;
use App\Models\Supplier;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Support\BillingActions;
use Tests\Support\DeliveryActions;
use Tests\Support\DeliveryScenario;
use Tests\Support\StockChecks;

/*
 * T-DASH-01 Admin Operasional's Beranda (A-DASH-01, A-PRJ-15): the Pekerjaan queue groups the projects by the next-step
 * rule that matches them first, adds purchases waiting for goods and counts waiting for posting, never shows the Owner's
 * figures and shows money only with `reports.view`. Today is 2026-06-10.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->unconfirmed = DeliveryScenario::make('C001');
    $this->ready = queueService('C002');
    $this->late = queueService('C003');
    $this->stale = queueService('C004');

    // C001: a sent Surat Jalan nobody confirmed (rule 8).
    $this->s = $this->unconfirmed;
    $this->actingAs($this->s->owner);
    DeliveryActions::stock();
    $this->sentDelivery = DeliveryActions::sent();

    // C002: a final invoice not yet marked billed (rule 12).
    $this->s = $this->ready;
    $this->readyInvoice = BillingActions::final(['kind' => 'full']);
    // C003: a billed invoice 40 days past its due date (rule 13).
    $this->s = $this->late;
    $this->lateInvoice = BillingActions::final(['kind' => 'full']);
    BillingActions::mark($this->lateInvoice, ['billed_date' => '2026-04-01', 'due_date' => '2026-05-01'])->assertSessionHasNoErrors();
    // C004: an invoice draft that has waited five days (rule 10).
    $this->s = $this->stale;
    BillingActions::draft(['kind' => 'full']);
    DB::table('documents')->where('project_id', $this->stale->project->id)->where('status', 'draft')->update(['created_at' => CarbonImmutable::now()->subDays(5)]);

    $this->admin = User::factory()->admin(Company::query()->get()->all())->create();
});

/** A running company project that only has a service, so the delivery rules do not apply. */
function queueService(string $code): DeliveryScenario
{
    $s = DeliveryScenario::make($code);
    ProjectItem::query()->where('project_id', $s->project->id)->where('kind', 'goods')->delete();
    BillingActions::prepare($s, 'none');

    return $s;
}

/** @return array<string, array<string, mixed>> The queue groups by key. */
function queueGroups(): array
{
    return collect(test()->get('/dashboard')->assertOk()->viewData('page')['props']['queue']['groups'])->keyBy('key')->all();
}

test('T-DASH-01 the queue puts each project in the group of the rule that matches it first', function () {
    $this->actingAs($this->admin);
    $groups = queueGroups();
    expect(array_keys($groups))->toBe(array_keys(WorkQueue::GROUPS))
        ->and($groups['overdue']['count'])->toBe(1)->and($groups['overdue']['rows'][0]['project_id'])->toBe($this->late->project->id)
        ->and($groups['overdue']['rows'][0]['detail'])->toBe('lewat 40 hari')->and($groups['overdue']['rows'][0]['step'])->toBe('Catat pembayaran, terlambat 40 hari')
        ->and($groups['ready_to_bill']['count'])->toBe(1)->and($groups['ready_to_bill']['rows'][0]['project_id'])->toBe($this->ready->project->id)
        ->and($groups['unconfirmed']['count'])->toBe(1)->and($groups['unconfirmed']['rows'][0]['project_id'])->toBe($this->unconfirmed->project->id)
        ->and($groups['stale_drafts']['count'])->toBe(1)->and($groups['stale_drafts']['rows'][0]['project_id'])->toBe($this->stale->project->id)
        ->and($groups['documents']['count'])->toBe(0)->and($groups['goods_pending']['count'])->toBe(0)->and($groups['counts_waiting']['count'])->toBe(0);
    $props = $this->get('/dashboard')->viewData('page')['props'];
    expect($props['queue']['total'])->toBe(4)
        ->and(array_column($props['queue']['strip'], 'label'))->toBe(['Terlambat dibayar', 'Siap ditagihkan', 'Dokumen', 'Barang belum diterima', 'Belum dikonfirmasi'])
        ->and(array_column($props['queue']['strip'], 'count'))->toBe([1, 1, 0, 0, 1]);
})->group('T-DASH-01');

test('T-DASH-01 a queue row says what the project list says and opens the place where the step is done', function () {
    $this->actingAs($this->admin);
    $list = collect($this->get('/projects?status=aktif')->viewData('page')['props']['projects']['data'])->keyBy('id');
    $groups = queueGroups();
    foreach (['overdue', 'ready_to_bill', 'unconfirmed', 'stale_drafts'] as $key) {
        $row = $groups[$key]['rows'][0];
        expect($row['step'])->toBe($list[$row['project_id']]['next_step'])->and($row['href'])->toStartWith($key === 'stale_drafts' ? '/documents/' : '/projects/'.$row['project_id']);
    }
    expect($groups['overdue']['rows'][0]['button'])->toBe(['label' => 'Catat pembayaran', 'href' => "/projects/{$this->late->project->id}/billing"])
        ->and($groups['unconfirmed']['rows'][0]['button'])->toBe(['label' => 'Konfirmasi diterima', 'href' => "/projects/{$this->unconfirmed->project->id}/deliveries"]);
})->group('T-DASH-01');

test('T-DASH-01 an admin sees the queue and the running projects, never the owner figures or the chart', function () {
    $this->actingAs($this->admin);
    $this->get('/dashboard')->assertInertia(fn (AssertableInertia $page) => $page->component('dashboard')->where('composition', 'admin')
        ->where('can_create', true)->where('money', null)->where('running_count', 4)
        ->missing('figures')->missing('chart')->missing('attention')->missing('checklist')->missing('activity')->missing('follow_up')
        ->has('running', 4)->missing('running.0.value'));
})->group('T-DASH-01');

test('T-DASH-01 money figures and project values show only with reports.view', function () {
    $reporter = User::factory()->admin(Company::query()->get()->all())->create(['can_reports' => true]);
    $this->actingAs($reporter);
    $this->get('/dashboard')->assertInertia(fn (AssertableInertia $page) => $page->where('composition', 'admin')
        ->where('money.receivable', 5_000_000)->where('money.overdue', 5_000_000)->where('money.unbilled', 5_000_000)
        ->has('running.0.value')->missing('figures')->missing('chart'));
    expect(queueGroups()['overdue']['rows'][0]['detail'])->toBe('Rp 5.000.000 · lewat 40 hari');
})->group('T-DASH-01');

test('T-DASH-01 without reports.view the whole page carries no money, the late projects of the queue included', function () {
    $this->actingAs($this->admin);
    $props = json_encode($this->get('/dashboard')->assertOk()->viewData('page')['props'], JSON_UNESCAPED_UNICODE);
    expect($props)->toContain('lewat 40 hari')->not->toContain('Rp ')->not->toContain('5.000.000')->not->toContain('5000000');
})->group('T-DASH-01');

test('T-DASH-01 the queue covers only the companies of the admin and follows the company filter', function () {
    $oneCompany = User::factory()->admin([$this->late->company, $this->ready->company])->create();
    $this->actingAs($oneCompany);
    $groups = queueGroups();
    expect($groups['overdue']['count'])->toBe(1)->and($groups['ready_to_bill']['count'])->toBe(1)->and($groups['unconfirmed']['count'])->toBe(0)->and($groups['stale_drafts']['count'])->toBe(0);
    $this->put('/preferences/company-filter', ['company' => (string) $this->ready->company->id])->assertRedirect();
    $groups = queueGroups();
    expect($groups['overdue']['count'])->toBe(0)->and($groups['ready_to_bill']['count'])->toBe(1);
    // A company outside the scope cannot be chosen, and nothing is stored.
    $this->put('/preferences/company-filter', ['company' => (string) $this->unconfirmed->company->id])->assertSessionHasErrors('company');
    expect($oneCompany->fresh()->company_filter_id)->toBe($this->ready->company->id);
})->group('T-DASH-01');

test('T-DASH-01 purchases waiting for goods and counts waiting for posting are company-level groups', function () {
    $supplier = Supplier::factory()->create(['name' => 'CV Pemasok Contoh']);
    $product = Product::factory()->create(['name' => 'Kertas A4 80 g', 'unit' => 'rim', 'track_stock' => true]);
    $this->actingAs($this->unconfirmed->owner);
    $this->post('/purchases', [
        'company_id' => $this->unconfirmed->company->id, 'client_uuid' => (string) Str::uuid(), 'supplier_id' => $supplier->id, 'project_id' => null,
        'tax_mode' => 'none', 'order_date' => '2026-06-09', 'po_title' => 'Surat Pesanan', 'delivery_address' => 'Gudang Contoh',
        'lines' => [['product_id' => $product->id, 'project_item_id' => null, 'name' => 'Kertas A4 80 g', 'specification' => null, 'quantity' => '10', 'unit' => 'rim', 'unit_price' => 52_000, 'into_stock' => true]],
    ])->assertSessionHasNoErrors();
    $purchase = Purchase::query()->latest('id')->firstOrFail();
    $this->post("/purchases/{$purchase->id}/ordered")->assertRedirect();

    StockChecks::stock($this->unconfirmed->company, $product, '10', 52_000);
    $this->post('/stock/counts', ['company_id' => $this->unconfirmed->company->id, 'scope' => 'all', 'client_uuid' => (string) Str::uuid()])->assertSessionHasNoErrors();
    $count = StockRecord::query()->where('type', 'count')->firstOrFail();
    $this->putJson("/stock/counts/{$count->id}/lines/{$product->id}", ['counted_quantity' => '8'])->assertOk();

    $this->actingAs($this->admin);
    $groups = queueGroups();
    expect($groups['goods_pending']['count'])->toBe(1)
        ->and($groups['goods_pending']['rows'][0])->toMatchArray(['title' => 'CV Pemasok Contoh · 1 baris · C001', 'step' => 'Terima barang',
            'href' => "/stock/receipts/create?purchase={$purchase->id}"])
        ->and($groups['counts_waiting']['count'])->toBe(1)
        ->and($groups['counts_waiting']['rows'][0])->toMatchArray(['detail' => '1 selisih', 'step' => 'Tinjau selisih', 'href' => "/stock/counts/{$count->id}/review"]);

    // Receiving everything clears the purchase from the queue.
    $this->actingAs($this->unconfirmed->owner);
    $this->post('/stock/receipts', [
        'company_id' => $this->unconfirmed->company->id, 'source' => 'purchase', 'purchase_id' => $purchase->id, 'record_date' => '2026-06-10', 'client_uuid' => (string) Str::uuid(),
        'lines' => [['purchase_line_id' => $purchase->lines()->value('id'), 'product_id' => $product->id, 'quantity' => '10', 'unit_cost' => 52_000]],
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->admin);
    expect(queueGroups()['goods_pending']['count'])->toBe(0);
})->group('T-DASH-01');

test('T-DASH-01 the queue is limited to ten rows a group and links to the whole list', function () {
    $this->actingAs($this->admin);
    foreach (range(1, 11) as $i) {
        $project = Project::factory()->for($this->ready->company)->for(Client::factory()->create())->active()
            ->withItems([['Jasa', '1', 1_000_000, 'service']])->create(['title' => "Proyek tambahan {$i}"]);
        DB::table('invoices')->insert([
            'company_id' => $this->ready->company->id, 'project_id' => $project->id, 'kind' => 'full', 'layout' => 'invoice', 'status' => 'draft',
            'tax_mode' => 'none', 'subtotal' => 1_000_000, 'total' => 1_000_000, 'client_uuid' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('invoices')->where('project_id', $project->id)->update(['status' => 'final', 'billed_date' => null]);
    }
    $group = queueGroups()['ready_to_bill'];
    expect($group['count'])->toBe(12)->and($group['rows'])->toHaveCount(10)->and($group['more'])->toBe(['label' => 'Lihat semua tagihan belum ditagihkan', 'href' => '/invoices?billing=belum']);
})->group('T-DASH-01');

test('T-DASH-01 an admin whose company has no project sees the empty state with Proyek baru', function () {
    $fresh = Company::factory()->create(['code' => 'C099', 'legal_name' => 'CV Baru Contoh']);
    $admin = User::factory()->admin($fresh)->create();
    $this->actingAs($admin);
    $this->get('/dashboard')->assertInertia(fn (AssertableInertia $page) => $page->where('composition', 'admin')->where('empty', true)->where('can_create', true)->where('queue.total', 0)->where('running', []));
})->group('T-DASH-01');

test('T-DASH-01 an admin whose scoped companies are all inactive receives can_create false (LJ-023)', function () {
    $inactive = Company::factory()->create([
        'code' => 'C098',
        'legal_name' => 'CV Nonaktif Contoh',
        'is_active' => false,
    ]);
    $admin = User::factory()->admin($inactive)->create();
    $this->actingAs($admin);
    $this->get('/dashboard')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('composition', 'admin')
        ->where('can_create', false));

    $active = Company::factory()->create([
        'code' => 'C097',
        'legal_name' => 'CV Aktif Contoh',
        'is_active' => true,
    ]);
    $admin->companies()->attach($active);
    $this->get('/dashboard')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('composition', 'admin')
        ->where('can_create', true));
})->group('T-DASH-01');
