<?php

use App\Enums\ProjectStatus;
use App\Enums\TaxMode;
use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\ClientContact;
use App\Models\ClientUnit;
use App\Models\Company;
use App\Models\CompanyTaxSetting;
use App\Models\Project;
use App\Models\ProjectItem;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/* T-PRJ-01 Create and duplicate projects; T-PRJ-02 edit, company change and client order (A-PRJ-01…03, 07, 08). */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->company = Company::factory()->create(['code' => 'C001']);
    $this->other = Company::factory()->create(['code' => 'C002']);
    $this->admin = User::factory()->admin([$this->company->id, $this->other->id])->create();
    $this->client = Client::factory()->create();
    $this->actingAs($this->admin);
});

function projectPayload(array $overrides = []): array
{
    return ['company_id' => test()->company->id, 'client_id' => test()->client->id, 'title' => 'Pengadaan ATK Contoh',
        'channel' => 'reguler', 'client_uuid' => (string) Str::uuid(), ...$overrides];
}

test('project numbers count per company and year, and the tax mode follows the company', function () {
    CompanyTaxSetting::query()->forceCreate(['company_id' => $this->other->id, 'effective_from' => '2026-01-01', 'is_pkp' => true,
        'ppn_rate' => '12.00', 'dpp_numerator' => 11, 'dpp_denominator' => 12, 'rounding' => 'half_up', 'created_by' => $this->admin->id]);

    $this->post('/projects', projectPayload())->assertRedirect()->assertSessionHasNoErrors();
    $this->post('/projects', projectPayload(['title' => 'Kedua']))->assertSessionHasNoErrors();
    $this->post('/projects', projectPayload(['company_id' => $this->other->id, 'title' => 'Lain']))->assertSessionHasNoErrors();

    expect(Project::query()->orderBy('id')->pluck('number')->all())->toBe(['C001-2026-001', 'C001-2026-002', 'C002-2026-001']);
    $first = Project::query()->where('number', 'C001-2026-001')->sole();
    expect($first->status)->toBe(ProjectStatus::Quotation)
        ->and($first->tax_mode->value)->toBe('none')
        ->and(Project::query()->where('number', 'C002-2026-001')->value('tax_mode'))->toBe(TaxMode::Exclusive)
        ->and(ActivityLog::query()->where('action', 'A-PRJ-01')->count())->toBe(3);
    $this->get('/projects')->assertOk();
    $this->get("/projects/{$first->id}")->assertOk();

    // A new year starts again at 001.
    $this->travelTo(CarbonImmutable::parse('2026-12-31 18:00:00', 'UTC')); // 1 January 2027 in WIB
    $this->post('/projects', projectPayload(['title' => 'Tahun baru']))->assertSessionHasNoErrors();
    expect(Project::query()->latest('id')->value('number'))->toBe('C001-2027-001');
})->group('T-PRJ-01');

test('creation accepts a tax choice only for a validated non-empty grid at an effective PKP company', function () {
    CompanyTaxSetting::query()->forceCreate(['company_id' => $this->other->id, 'effective_from' => '2026-01-01', 'is_pkp' => true,
        'ppn_rate' => '12.00', 'dpp_numerator' => 11, 'dpp_denominator' => 12, 'rounding' => 'half_up', 'created_by' => $this->admin->id]);
    $rows = [['kind' => 'goods', 'name' => 'Kertas A4', 'quantity' => '1', 'unit' => 'rim', 'unit_price' => 58000]];
    foreach ([
        [$this->company->id, [], 'exclusive', TaxMode::None],
        [$this->company->id, $rows, 'inclusive', TaxMode::None],
        [$this->other->id, [], 'none', TaxMode::Exclusive],
        [$this->other->id, $rows, 'inclusive', TaxMode::Inclusive],
        [$this->other->id, $rows, 'none', TaxMode::None],
    ] as [$companyId, $items, $mode, $expected]) {
        $payload = projectPayload(['company_id' => $companyId, 'items' => $items, 'tax_mode' => $mode]);
        $this->post('/projects', $payload)->assertSessionHasNoErrors();
        $project = Project::query()->where('client_uuid', $payload['client_uuid'])->sole();
        expect($project->tax_mode)->toBe($expected)
            ->and($project->items()->count())->toBe(count($items));
    }

    $this->post('/projects', projectPayload(['company_id' => $this->other->id, 'items' => $rows, 'tax_mode' => 'forged']))
        ->assertSessionHasErrors('tax_mode');
    expect(Project::query()->count())->toBe(5);
})->group('T-PRJ-01', 'T-SEC-06');

test('the company must be active and in scope, and the unit and PIC must belong to the client', function () {
    $outside = Company::factory()->create();
    $this->post('/projects', projectPayload(['company_id' => $outside->id]))->assertSessionHasErrors('company_id');

    Company::query()->whereKey($this->other->id)->update(['is_active' => false]);
    $this->admin->forgetScope();
    // BR-05 (JOGJA-DEF-011): a deactivated company stays in the admin's scope, and admin and owner are told it is inactive.
    $this->post('/projects', projectPayload(['company_id' => $this->other->id]))
        ->assertSessionHasErrors(['company_id' => 'Perusahaan tidak aktif.']);
    $this->actingAs(User::factory()->owner()->create());
    $this->post('/projects', projectPayload(['company_id' => $this->other->id]))
        ->assertSessionHasErrors(['company_id' => 'Perusahaan tidak aktif.']);

    $foreignUnit = new ClientUnit(['name' => 'Unit lain']);
    $foreignUnit->client_id = Client::factory()->create()->id;
    $foreignUnit->save();
    $this->post('/projects', projectPayload(['client_unit_id' => $foreignUnit->id]))->assertSessionHasErrors('client_unit_id');
    $inactive = Client::factory()->create(['is_active' => false]);
    $this->post('/projects', projectPayload(['client_id' => $inactive->id]))->assertSessionHasErrors(['client_id' => 'Klien tidak aktif.']);
    expect(Project::query()->count())->toBe(0);
})->group('T-PRJ-01');

test('an admin continues the existing projects of a deactivated company but starts no new project there', function () {
    $project = Project::factory()->for($this->other)->for($this->client)->active()->withItems([['Kertas A4', '10', 58000]])->create();
    Company::query()->whereKey($this->other->id)->update(['is_active' => false]);
    $this->admin->forgetScope();

    // BR-05 (JOGJA-DEF-011): the existing project is still found, listed and edited by the granted admin.
    expect($this->admin->companyIds())->toBe([$this->company->id, $this->other->id]);
    $this->get("/projects/{$project->id}")->assertOk();
    $this->get('/projects')->assertOk()->assertInertia(fn ($page) => $page->where('companies', fn ($companies) => collect($companies)
        ->firstWhere('id', $this->other->id)['is_active'] === false));
    $this->patch("/projects/{$project->id}", ['company_id' => $this->other->id, 'client_id' => $this->client->id, 'title' => 'Tetap berjalan',
        'channel' => 'reguler', 'version' => $project->fresh()->version])->assertSessionHasNoErrors();
    expect($project->fresh()->title)->toBe('Tetap berjalan');

    // No new project there: neither created nor duplicated, and an existing project is not moved into it.
    $this->post('/projects', projectPayload(['company_id' => $this->other->id]))->assertSessionHasErrors(['company_id' => 'Perusahaan tidak aktif.']);
    $this->post("/projects/{$project->id}/duplicate", ['company_id' => $this->other->id, 'title' => 'Salinan', 'client_uuid' => (string) Str::uuid()])
        ->assertSessionHasErrors(['company_id' => 'Perusahaan tidak aktif.']);
    $mine = Project::factory()->for($this->company)->for($this->client)->create();
    $this->patch("/projects/{$mine->id}", ['company_id' => $this->other->id, 'client_id' => $this->client->id, 'title' => $mine->title,
        'channel' => 'reguler', 'version' => $mine->fresh()->version])->assertSessionHasErrors(['company_id' => 'Perusahaan tidak aktif.']);
    expect(Project::query()->where('company_id', $this->other->id)->count())->toBe(1);

    // A company that is not granted stays out of scope (404), active or not.
    $this->admin->companies()->detach($this->other->id);
    $this->admin->forgetScope();
    $this->get("/projects/{$project->id}")->assertNotFound();
})->group('T-PRJ-01');

test('a repeated client_uuid creates one project and a different payload with it is refused', function () {
    $payload = projectPayload();
    $first = $this->post('/projects', $payload);
    $again = $this->post('/projects', $payload);

    expect(Project::query()->count())->toBe(1)
        ->and($again->headers->get('Location'))->toBe($first->headers->get('Location'));

    $this->post('/projects', [...$payload, 'title' => 'Isi lain'])->assertSessionHas('inertia.flash_data.toast.code', 'IDEMPOTENCY_MISMATCH');
    $this->postJson('/projects', [...$payload, 'title' => 'Isi lain'])->assertStatus(409)->assertJsonPath('error.code', 'IDEMPOTENCY_MISMATCH');
    expect(Project::query()->count())->toBe(1);
    // The counter gave the value back: the next project is 002, not 003.
    $this->post('/projects', projectPayload(['title' => 'Berikut']))->assertSessionHasNoErrors();
    expect(Project::query()->latest('id')->value('number'))->toBe('C001-2026-002');
})->group('T-PRJ-01');

test('duplicating copies client, unit, PIC, channel, items and facts only, with a new number', function () {
    $unit = new ClientUnit(['name' => 'SD Contoh']);
    $unit->client_id = $this->client->id;
    $unit->save();
    $contact = new ClientContact(['name' => 'PIC Contoh', 'roles' => ['pic']]);
    $contact->client_id = $this->client->id;
    $contact->save();
    $source = Project::factory()->for($this->company)->for($this->client)->active()
        ->withItems([['Kertas A4', '10', 58000], ['Pemasangan', '1', 250000, 'service']])
        ->create(['number' => 'C001-2026-007', 'client_unit_id' => $unit->id, 'client_contact_id' => $contact->id,
            'channel' => 'siplah', 'facts' => ['f01' => 'Gedung Contoh']]);

    $this->post("/projects/{$source->id}/duplicate", ['company_id' => $this->other->id, 'title' => 'Salinan', 'client_uuid' => (string) Str::uuid()])
        ->assertRedirect()->assertSessionHasNoErrors();

    $copy = Project::query()->where('title', 'Salinan')->sole();
    expect($copy->number)->toBe('C002-2026-001')
        ->and($copy->company_id)->toBe($this->other->id)
        ->and([$copy->client_id, $copy->client_unit_id, $copy->client_contact_id, $copy->channel])
        ->toBe([$this->client->id, $unit->id, $contact->id, 'siplah'])
        ->and($copy->facts)->toBe(['f01' => 'Gedung Contoh'])
        ->and($copy->status)->toBe(ProjectStatus::Quotation)
        ->and($copy->hasClientOrder())->toBeFalse()
        ->and($copy->items()->get(['name', 'quantity', 'unit_price', 'kind', 'company_id'])->toArray())->toBe([
            ['name' => 'Kertas A4', 'quantity' => '10.000', 'unit_price' => 58000, 'kind' => 'goods', 'company_id' => $this->other->id],
            ['name' => 'Pemasangan', 'quantity' => '1.000', 'unit_price' => 250000, 'kind' => 'service', 'company_id' => $this->other->id],
        ])
        ->and(session('inertia.flash_data.toast.message'))->toBe('Proyek C002-2026-001 dibuat dari C001-2026-007.');
})->group('T-PRJ-01');

test('a project outside the company scope is a 404', function () {
    $foreign = Project::factory()->create();
    $this->get("/projects/{$foreign->id}")->assertNotFound();
    $this->get("/projects/{$foreign->id}/items")->assertNotFound();
    $this->patch("/projects/{$foreign->id}", [])->assertNotFound();
    $this->put("/projects/{$foreign->id}/items", [])->assertNotFound();
    $this->get('/projects/abc')->assertNotFound();
})->group('T-PRJ-01');

test('editing checks the version and moves the project with its items to another company', function () {
    $project = Project::factory()->for($this->company)->for($this->client)->withItems([['Kertas', '1', 1000]])->create();
    $payload = ['company_id' => $this->other->id, 'client_id' => $this->client->id, 'title' => 'Judul baru', 'channel' => 'reguler'];

    $this->patch("/projects/{$project->id}", [...$payload, 'version' => 1])->assertSessionHasNoErrors();
    $project->refresh();
    expect([$project->title, $project->company_id, $project->version, $project->number])->toBe(['Judul baru', $this->other->id, 2, 'C002-2026-001'])
        ->and($project->items()->value('company_id'))->toBe($this->other->id)
        ->and(ActivityLog::query()->where('action', 'A-PRJ-03')->value('changes'))->toHaveKeys(['title', 'company_id', 'number']);

    // A stale version writes nothing and says who saved last.
    $this->patch("/projects/{$project->id}", [...$payload, 'title' => 'Telat', 'version' => 1])
        ->assertSessionHas('inertia.flash_data.toast.code', 'STALE_VERSION');
    $this->patchJson("/projects/{$project->id}", [...$payload, 'title' => 'Telat', 'version' => 1])->assertStatus(409);
    expect($project->fresh()->title)->toBe('Judul baru');
})->group('T-PRJ-02');

test('recording the client order moves Penawaran to Berjalan; future dates are refused; removing it goes back', function () {
    $empty = Project::factory()->for($this->company)->create();
    $order = ['client_order_kind' => 'spk', 'client_order_number' => 'SPK/01/2026', 'client_order_date' => '2026-06-10'];
    $this->post("/projects/{$empty->id}/client-order", $order)
        ->assertSessionHasErrors(['client_order_kind' => 'Isi barang dan harga terlebih dahulu.']);

    $project = Project::factory()->for($this->company)->withItems([['Kertas', '1', 1000]])->create();
    $this->post("/projects/{$project->id}/client-order", [...$order, 'client_order_date' => '2026-06-11'])
        ->assertSessionHasErrors(['client_order_date' => 'Tanggal tidak boleh setelah hari ini.']);
    // Without a final Penawaran the approved-quotation kind has nothing to point at.
    $this->post("/projects/{$project->id}/client-order", [...$order, 'client_order_kind' => 'penawaran_disetujui'])
        ->assertSessionHasErrors('quotation_id');

    $this->post("/projects/{$project->id}/client-order", $order)->assertRedirect("/projects/{$project->id}/order")->assertSessionHasNoErrors();
    $project->refresh();
    expect($project->status)->toBe(ProjectStatus::Active)
        ->and([$project->client_order_kind, $project->client_order_number, $project->client_order_date->toDateString()])
        ->toBe(['spk', 'SPK/01/2026', '2026-06-10'])
        ->and(session('inertia.flash_data.toast.message'))->toBe('Pesanan klien dicatat. Langkah berikutnya diperbarui.');
    $this->post("/projects/{$project->id}/client-order", $order)->assertSessionHasErrors(['client_order_kind' => 'Pesanan klien sudah dicatat.']);

    // Undo while nothing was delivered or invoiced: back to Penawaran, and the toast offers to record it again.
    $this->delete("/projects/{$project->id}/client-order")->assertSessionHasNoErrors();
    $project->refresh();
    expect($project->status)->toBe(ProjectStatus::Quotation)
        ->and($project->hasClientOrder())->toBeFalse()
        ->and(session('inertia.flash_data.toast.message'))->toBe('Pesanan klien dihapus.')
        ->and(session('inertia.flash_data.toast.undo.data'))->toBe($order)
        ->and(ActivityLog::query()->whereIn('action', ['A-PRJ-07', 'A-PRJ-08'])->count())->toBe(2);
    $this->delete("/projects/{$project->id}/client-order")->assertSessionHasErrors('client_order');
})->group('T-PRJ-02');

test('closed projects cannot be edited', function () {
    $project = Project::factory()->for($this->company)->create(['status' => ProjectStatus::Cancelled, 'cancelled_at' => now(), 'cancel_reason' => 'Dibatalkan klien contoh']);
    $this->patch("/projects/{$project->id}", ['company_id' => $this->company->id, 'client_id' => $project->client_id,
        'title' => 'X', 'channel' => 'reguler', 'version' => 1])->assertSessionHasErrors(['title' => 'Proyek sudah selesai atau batal, jadi tidak bisa diubah.']);
    $this->put("/projects/{$project->id}/items", ['version' => 1, 'tax_mode' => 'none', 'items' => []])->assertSessionHasErrors('items');
})->group('T-PRJ-02');

test('the workspace shows the next step with a button only where the user may act and the target exists', function () {
    $project = Project::factory()->for($this->company)->withItems([['Kertas', '1', 1000]])->create();
    $page = $this->get("/projects/{$project->id}")->assertOk()->viewData('page')['props'];
    // Rule 3: Buat penawaran creates the Penawaran draft (A-DOC-02); the page adds the client_uuid.
    expect($page['nextStep']['rule'])->toBe(3)
        ->and($page['nextStep']['button'])->toBe(['label' => 'Buat penawaran', 'href' => "/projects/{$project->id}/documents", 'method' => 'post', 'data' => ['type' => 'PNW']])
        ->and($page['nextStep']['secondary'])->toBe(['label' => 'Klien langsung memesan', 'href' => "/projects/{$project->id}/order?catat=1"])
        ->and($page['stage'])->toBe('order')
        ->and(collect($page['rail'])->pluck('state', 'key')->all())
        ->toBe(['items' => 'done', 'order' => 'current', 'deliveries' => 'todo', 'billing' => 'todo', 'completion' => 'todo']);

    $empty = Project::factory()->for($this->company)->create();
    $page = $this->get("/projects/{$empty->id}")->assertOk()->viewData('page')['props'];
    expect($page['nextStep']['button'])->toBe(['label' => 'Isi barang', 'href' => "/projects/{$empty->id}/items"])
        ->and($page['stage'])->toBe('items');
})->group('T-PRJ-04');

test('T-PRJ-01 when no active company exists the Owner dashboard and projects index receive empty active companies (LJ-023)', function () {
    Company::query()->update(['is_active' => false]);
    $owner = User::factory()->owner()->create();
    $this->actingAs($owner);

    $this->dashboardContract('/dashboard', fn ($page) => $page
        ->where('composition', 'owner')
        ->where('empty', true)
        ->where('companies', fn ($companies) => collect($companies)->every(fn ($c) => $c['is_active'] === false)));

    $this->get('/projects')->assertOk()->assertInertia(fn ($page) => $page
        ->where('canManage', true)
        ->where('companies', fn ($companies) => collect($companies)->every(fn ($c) => $c['is_active'] === false)));
})->group('T-PRJ-01');

test('T-PRJ-01 a workspace follows its project through the editor stages, switch and revocation', function () {
    $this->post('/projects', projectPayload(['title' => 'Arsip ruang rapat']))->assertSessionHasNoErrors();
    $this->post('/projects', projectPayload(['title' => 'Meja dan kursi']))->assertSessionHasNoErrors();
    $this->post('/projects', projectPayload(['company_id' => $this->other->id, 'title' => 'Perusahaan kedua']))->assertSessionHasNoErrors();
    [$a, $b, $c] = Project::query()->orderBy('id')->get();
    $this->get("/projects/{$a->id}/documents")->assertInertia(fn ($page) => $page
        ->where('workspace.active', $a->id)->where('workspace.company', $this->company->id)
        ->where('workspace.recent.0.title', $a->title)->has('workspace.recent', 1));
    $this->get("/projects/{$b->id}/items")->assertInertia(fn ($page) => $page
        ->where('workspace.active', $b->id)->where('workspace.recent.1.id', $a->id)
        ->where('workspace.recent.0.documents', "/projects/{$b->id}/documents"));
    $this->get("/projects/{$a->id}/activity")->assertInertia(fn ($page) => $page
        ->where('workspace.active', $a->id)->where('workspace.recent.0.id', $a->id)->has('workspace.recent', 2));
    $this->from("/projects/{$a->id}/activity")->put('/preferences/company-filter', ['company' => $this->other->id])
        ->assertRedirect('/projects');
    $this->get('/projects')->assertInertia(fn ($page) => $page->where('workspace.active', null)->has('workspace.recent', 0));
    $this->get("/projects/{$c->id}/documents")->assertInertia(fn ($page) => $page
        ->where('workspace.recent.0.id', $c->id)->has('workspace.recent', 1));

    $this->admin->companies()->detach($this->other->id);
    $this->admin->forgetScope();
    $this->get("/projects/{$c->id}")->assertNotFound();
    $this->get('/projects')->assertInertia(fn ($page) => $page
        ->where('workspace.active', null)->has('workspace.recent', 2)
        ->where('workspace.recent.0.id', $a->id)->where('workspace.recent.1.id', $b->id));
})->group('T-PRJ-01');

test('T-PRJ-01 the optional panel does not disclose PO or cost actions without purchase access', function () {
    $this->admin->forceFill(['can_purchases' => false, 'can_profit' => false])->save();
    $this->post('/projects', projectPayload())->assertSessionHasNoErrors();
    $project = Project::query()->sole();
    // A new project has suggestions only. Save a real pack so the disclosure assertions exercise actual rows.
    $this->put("/projects/{$project->id}/document-pack", ['types' => ['PNW', 'SJ', 'INV', 'KW'], 'uploads' => []])
        ->assertSessionHasNoErrors()->assertRedirect();
    $initial = $this->get("/projects/{$project->id}/items")->assertInertia(fn ($page) => $page
        ->missing('workDocuments')->where('workspace.recent.0.costs', null)
        ->where('canSeePurchasePrices', false));
    $response = $this->withHeaders([
        'X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'projects/show',
        'X-Inertia-Version' => (string) $initial->inertiaPage()['version'],
        'X-Inertia-Partial-Data' => 'workDocuments',
    ])->get("/projects/{$project->id}/items");
    $response->assertOk()->assertJsonPath('props.workDocuments.project_id', $project->id);
    $panel = $response->json('props.workDocuments');
    expect($panel)->toHaveKeys(['rows', 'ready', 'drafts', 'final'])->and($panel['rows'])->not->toBeEmpty();
    foreach ($panel['rows'] as $row) {
        expect(array_keys($row))->toBe(['key', 'label', 'context', 'state', 'done', 'required', 'reason', 'href'])
            ->and($row['label'])->not->toContain('Purchase Order');
    }
    $this->get("/projects/{$project->id}/costs")->assertForbidden();
})->group('T-PRJ-01');

test('T-V3-PROJECT creates a project and its lines once, rolling everything back on a failed amount', function () {
    $row = ['kind' => 'goods', 'name' => 'Kertas', 'quantity' => '1.5', 'unit' => 'rim', 'unit_price' => 15701];
    $data = projectPayload(['items' => [$row]]);
    $this->post('/projects', [...$data, 'items' => [[...$row, 'quantity' => '0']]])->assertSessionHasErrors('items.0.quantity');
    $this->post('/projects', [...$data, 'items' => [[...$row, 'id' => 25]]])->assertSessionHasErrors('items.0.id');
    expect(Project::query()->count())->toBe(0)
        ->and(ActivityLog::query()->where('action', 'A-PRJ-01')->count())->toBe(0);
    $this->post('/projects', $data)->assertSessionHasNoErrors();
    $project = Project::query()->sole();
    $this->post('/projects', $data)->assertSessionHasNoErrors()->assertRedirect("/projects/{$project->id}/documents");
    expect(Project::query()->count())->toBe(1)
        ->and($project->number)->toBe('C001-2026-001')
        ->and(ProjectItem::query()->where('project_id', $project->id)->sole()->amount)->toBe(23552)
        ->and(ActivityLog::query()->where('action', 'A-PRJ-04')->count())->toBe(1);
})->group('T-PRJ-01');
