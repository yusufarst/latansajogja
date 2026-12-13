<?php

use App\Domain\Money\LineAmount;
use App\Domain\Money\TaxCalculator;
use App\Domain\Money\TaxSettings;
use App\Domain\Projects\ProjectProgress;
use App\Domain\Projects\ProjectTotals;
use App\Enums\TaxMode;
use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\CompanyTaxSetting;
use App\Models\Product;
use App\Models\Project;
use App\Models\ProjectItem;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/* T-ITEM-01 Saving the item grid (A-PRJ-04, BR-14–BR-16). */

beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->user = User::factory()->admin([$this->company->id])->create();
    $this->actingAs($this->user);
    $this->project = Project::factory()->for($this->company)
        ->withItems([['Kertas A4', '10', 58000], ['Pulpen', '48', 4000]])->create();
});

afterEach(fn () => ProjectProgress::fake());

function rowsOf(Project $project): array
{
    return ProjectItem::query()->where('project_id', $project->id)->orderBy('position')->get()
        ->map(fn ($i) => ['id' => $i->id, 'product_id' => $i->product_id, 'kind' => $i->kind, 'name' => $i->name,
            'specification' => $i->specification, 'quantity' => rtrim(rtrim($i->quantity, '0'), '.'), 'unit' => $i->unit, 'unit_price' => $i->unit_price])
        ->all();
}

test('saving replaces the item set atomically, keeps row IDs and raises the version', function () {
    $rows = rowsOf($this->project);
    $rows[0]['quantity'] = '12.5';
    $rows[0]['specification'] = '80 gram, putih';
    unset($rows[1]);
    $product = Product::factory()->service()->create(['name' => 'Jasa Antar']);
    $rows[] = ['id' => null, 'product_id' => $product->id, 'kind' => 'goods', 'name' => 'Jasa Antar', 'quantity' => '1', 'unit' => 'paket', 'unit_price' => 25000];

    $this->put("/projects/{$this->project->id}/items", ['version' => 1, 'tax_mode' => 'none', 'items' => array_values($rows)])
        ->assertSessionHasNoErrors()->assertSessionHas('inertia.flash_data.toast.message', 'Tersimpan.');

    $items = ProjectItem::query()->where('project_id', $this->project->id)->orderBy('position')->get();
    expect($items)->toHaveCount(2)
        ->and($items[0]->id)->toBe($rows[0]['id'])
        ->and([$items[0]->quantity, $items[0]->amount, $items[0]->specification])->toBe(['12.500', 725000, '80 gram, putih'])
        // A catalogue product decides goods or service.
        ->and([$items[1]->position, $items[1]->kind, $items[1]->company_id])->toBe([2, 'service', $this->company->id])
        ->and($this->project->fresh()->version)->toBe(2);
    $log = ActivityLog::query()->where('action', 'A-PRJ-04')->sole();
    expect($log->changes['items'][1])->toBe('1 ditambah, 1 diubah, 1 dihapus')
        ->and($log->changes['total'])->toBe([772000, 750000]);
})->group('T-ITEM-01');

test('one bad row refuses the whole save with the error on that cell', function () {
    $rows = rowsOf($this->project);
    $before = $rows;
    $rows[0]['quantity'] = '9';
    $rows[1]['quantity'] = '1.2345';
    $rows[] = ['id' => null, 'kind' => 'goods', 'name' => ' ', 'quantity' => '0', 'unit' => 'pcs', 'unit_price' => -1];

    $this->put("/projects/{$this->project->id}/items", ['version' => 1, 'tax_mode' => 'none', 'items' => $rows])
        ->assertSessionHasErrors(['items.1.quantity', 'items.2.name', 'items.2.unit_price']);
    $this->put("/projects/{$this->project->id}/items", ['version' => 1, 'tax_mode' => 'none', 'items' => [
        ['id' => null, 'kind' => 'goods', 'name' => 'Nol', 'quantity' => '0.000', 'unit' => 'pcs', 'unit_price' => 1],
    ]])->assertSessionHasErrors(['items.0.quantity']);
    // A row of another project is not accepted.
    $foreign = Project::factory()->for($this->company)->withItems([['Asing', '1', 1]])->create();
    $foreignRow = rowsOf($foreign)[0];
    $this->put("/projects/{$this->project->id}/items", ['version' => 1, 'tax_mode' => 'none', 'items' => [$foreignRow]])
        ->assertSessionHasErrors(['items.0.name']);

    expect(rowsOf($this->project))->toBe($before)->and($this->project->fresh()->version)->toBe(1);
})->group('T-ITEM-01');

test('a stale version writes nothing', function () {
    $rows = rowsOf($this->project);
    $this->put("/projects/{$this->project->id}/items", ['version' => 1, 'tax_mode' => 'none', 'items' => $rows])->assertSessionHasNoErrors();
    $this->put("/projects/{$this->project->id}/items", ['version' => 1, 'tax_mode' => 'exclusive', 'items' => []])
        ->assertSessionHas('inertia.flash_data.toast.code', 'STALE_VERSION');
    $this->putJson("/projects/{$this->project->id}/items", ['version' => 1, 'tax_mode' => 'exclusive', 'items' => []])->assertStatus(409);
    expect(ProjectItem::query()->where('project_id', $this->project->id)->count())->toBe(2)
        ->and($this->project->fresh()->tax_mode)->toBe(TaxMode::None);
})->group('T-ITEM-01');

test('a quantity below the delivered quantity is refused and delivered or invoiced rows cannot be deleted', function () {
    $rows = rowsOf($this->project);
    ProjectProgress::fake([$rows[0]['id'] => '6.000'], [$rows[1]['id'] => '10.000']);

    $low = $rows;
    $low[0]['quantity'] = '5';
    $this->put("/projects/{$this->project->id}/items", ['version' => 1, 'tax_mode' => 'none', 'items' => $low])
        ->assertSessionHasErrors(['items.0.quantity' => 'Jumlah tidak boleh di bawah yang sudah dikirim (6 pcs).']);
    $this->put("/projects/{$this->project->id}/items", ['version' => 1, 'tax_mode' => 'none', 'items' => [$rows[0]]])
        ->assertSessionHasErrors(['items' => 'Baris ini sudah dikirim atau ditagih, jadi tidak bisa dihapus. (Pulpen)']);

    $ok = $rows;
    $ok[0]['quantity'] = '6';
    $this->put("/projects/{$this->project->id}/items", ['version' => 1, 'tax_mode' => 'none', 'items' => $ok])->assertSessionHasNoErrors();
    $page = $this->get("/projects/{$this->project->id}/items")->assertOk()->viewData('page');
    expect($page['props']['items'][0]['delivered'])->toBe('6.000')
        ->and($page['props']['items'][1]['locked'])->toBeTrue();
})->group('T-ITEM-01');

test('DEF-012: a quantity below the invoiced quantity is refused, and a delivered or invoiced row keeps its product and kind', function () {
    $rows = rowsOf($this->project);
    $product = Product::factory()->create(['name' => 'Pulpen Biru', 'kind' => 'goods']);
    ProjectProgress::fake([$rows[0]['id'] => '2.000'], [$rows[1]['id'] => '30.000']);
    $put = fn (array $items) => $this->put("/projects/{$this->project->id}/items", ['version' => 1, 'tax_mode' => 'none', 'items' => $items]);

    $low = $rows;
    $low[1]['quantity'] = '20';
    $put($low)->assertSessionHasErrors(['items.1.quantity' => 'Jumlah tidak boleh di bawah yang sudah ditagih (30 pcs).']);

    $kind = $rows;
    $kind[0]['kind'] = 'service';
    $put($kind)->assertSessionHasErrors(['items.0.name' => 'Barang dan jenis baris ini tidak bisa diganti karena sudah dikirim atau ditagih.']);
    $swap = $rows;
    $swap[1]['product_id'] = $product->id;
    $put($swap)->assertSessionHasErrors(['items.1.name' => 'Barang dan jenis baris ini tidak bisa diganti karena sudah dikirim atau ditagih.']);
    expect(rowsOf($this->project))->toBe($rows)->and($this->project->fresh()->version)->toBe(1);

    // The quantity may stay at what is invoiced, and the wording of a row may still change.
    $ok = $rows;
    $ok[1]['quantity'] = '30';
    $ok[0]['name'] = 'Kertas A4 80 g';
    $put($ok)->assertSessionHasNoErrors();
    expect(ProjectItem::query()->whereKey($rows[0]['id'])->value('name'))->toBe('Kertas A4 80 g');
})->group('T-ITEM-01');

test('line amounts round half up with 3-decimal quantities, equal in PHP and in the generated column', function () {
    $vectors = json_decode(file_get_contents(base_path('tests/fixtures/project-money.json')), true);
    foreach ($vectors['lines'] as $i => $line) {
        expect(LineAmount::of($line['quantity'], $line['unit_price']))->toBe($line['amount']);
        $item = new ProjectItem(['position' => 10 + $i, 'kind' => 'goods', 'name' => 'Vektor', 'quantity' => $line['quantity'],
            'unit' => 'pcs', 'unit_price' => $line['unit_price']]);
        $item->forceFill(['company_id' => $this->company->id, 'project_id' => $this->project->id])->save();
        expect((int) DB::table('project_items')->where('id', $item->id)->value('amount'))->toBe($line['amount'], "{$line['quantity']} × {$line['unit_price']}");
    }
    expect(fn () => LineAmount::of('1.2345', 1))->toThrow(InvalidArgumentException::class)
        ->and(fn () => LineAmount::of('99999999999.999', 999999999999))->toThrow(InvalidArgumentException::class);
    $this->put("/projects/{$this->project->id}/items", ['version' => 1, 'tax_mode' => 'none', 'items' => [
        ['id' => null, 'kind' => 'goods', 'name' => 'Besar', 'quantity' => '99999999999', 'unit' => 'pcs', 'unit_price' => 999999999999],
    ]])->assertSessionHasErrors(['items.0.unit_price' => 'Jumlah baris terlalu besar.']);
})->group('T-ITEM-01');

test('totals follow the tax mode per document and add money only', function () {
    CompanyTaxSetting::query()->forceCreate(['company_id' => $this->company->id, 'effective_from' => '2026-01-01', 'is_pkp' => true,
        'ppn_rate' => '12.00', 'dpp_numerator' => 11, 'dpp_denominator' => 12, 'rounding' => 'half_up', 'created_by' => $this->user->id]);
    $settings = new TaxSettings(true, '12.00', 11, 12, 'half_up');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));

    foreach (TaxMode::cases() as $mode) {
        $this->project->forceFill(['tax_mode' => $mode])->save();
        expect(ProjectTotals::of($this->project->fresh())->toArray())->toBe(TaxCalculator::compute(772000, $mode, $settings)->toArray());
    }
    // 10 rim and 48 pcs are never added together: the only aggregate is money.
    expect(ProjectTotals::of($this->project->fresh())->subtotal)->toBe(580000 + 192000);
    $vectors = json_decode(file_get_contents(base_path('tests/fixtures/project-money.json')), true);
    foreach ($vectors['totals'] as $v) {
        $s = $v['settings'];
        expect(TaxCalculator::compute($v['subtotal'], TaxMode::from($v['mode']), new TaxSettings($s['is_pkp'], $s['ppn_rate'], $s['dpp_numerator'], $s['dpp_denominator'], $s['rounding']))->toArray())
            ->toBe($v['expected']);
    }
})->group('T-ITEM-01');
