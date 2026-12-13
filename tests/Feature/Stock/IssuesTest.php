<?php

use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\Product;
use App\Models\Project;
use App\Models\StockRecord;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Support\StockChecks;

/*
 * T-STK-04 *Keluarkan barang* (S-46, A-STK-03, A-STK-02 for an issue; BR-105, BR-102, BR-103, BR-83): the reason rules,
 * the moving-average value, the BK number on saving, project cost, cancelling with a reason, the scope and the
 * database guards. The parallel-issue race is in tests/Concurrency.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->company = Company::factory()->create(['code' => 'C001', 'legal_name' => 'CV Contoh C001', 'city' => 'Yogyakarta']);
    $this->paper = Product::factory()->create(['name' => 'Kertas A4 80 g', 'unit' => 'rim', 'kind' => 'goods', 'track_stock' => true]);
    $this->pen = Product::factory()->create(['name' => 'Pulpen Hitam', 'unit' => 'pcs', 'kind' => 'goods', 'track_stock' => true]);
    $this->owner = User::factory()->owner()->create();
    $this->actingAs($this->owner);
    $this->project = Project::factory()->for($this->company)->active()->create(['title' => 'Pengadaan ATK Contoh']);
});

function bk(array $lines, array $overrides = []): TestResponse
{
    return StockChecks::issue(test()->company, $lines, $overrides);
}

test('an issue removes the quantity at the moving average, numbers the record BK on saving and logs it', function () {
    // BR-102: 10 pcs worth 20.000 + receive 5 @ 2.600 → 15 pcs worth 33.000; issue 4 → mulDiv(33.000, 4, 15) = 8.800.
    StockChecks::stock($this->company, $this->pen, '10', 2_000);
    StockChecks::stock($this->company, $this->pen, '5', 2_600);

    $response = bk([['product_id' => $this->pen->id, 'quantity' => '4']], ['client_uuid' => $uuid = (string) Str::uuid()]);
    $response->assertRedirect('/stock/issues/create?company='.$this->company->id)->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.issueResult.record.number', 'BK-C001-2026-0001')
        ->assertSessionHas('inertia.flash_data.issueResult.message', 'Pengeluaran BK-C001-2026-0001 tersimpan.');

    $record = StockRecord::query()->where('type', 'issue')->sole();
    expect($record->number)->toBe('BK-C001-2026-0001')->and($record->status)->toBe('posted')->and($record->reason)->toBe('own_use')
        ->and($record->sequence)->toBe(1)->and($record->period_key)->toBe('2026')->and($record->client_uuid)->toBe($uuid)
        ->and($record->project_id)->toBeNull();
    $movement = DB::table('stock_movements')->where('kind', 'issue')->sole();
    expect($movement->quantity)->toBe('-4.000')->and($movement->value)->toBe(-8_800)->and($movement->project_id)->toBeNull()
        ->and($movement->business_date)->toBe('2026-06-10')->and($movement->created_by)->toBe($this->owner->id)
        ->and(StockChecks::balance($this->company, $this->pen)->quantity)->toBe('11.000')
        ->and(StockChecks::balance($this->company, $this->pen)->value)->toBe(24_200);
    $line = $record->lines()->sole();
    expect($line->product_id)->toBe($this->pen->id)->and((string) $line->quantity)->toBe('4.000')->and($movement->stock_record_line_id)->toBe($line->id);
    $log = ActivityLog::query()->where('action', 'A-STK-03')->sole();
    expect($log->company_id)->toBe($this->company->id)->and($log->subject_id)->toBe($record->id);
    StockChecks::ledgerBalanced();
})->group('T-STK-04');

test('the non-divisible example holds: 3 pcs worth 10.000, issue 1 = 3.333, then issue 2 = 6.667', function () {
    // 1 @ 3.334 and 2 @ 3.333 make 3 pcs worth exactly 10.000.
    StockChecks::stock($this->company, $this->pen, '1', 3_334);
    StockChecks::stock($this->company, $this->pen, '2', 3_333);
    expect(StockChecks::balance($this->company, $this->pen)->value)->toBe(10_000);

    bk([['product_id' => $this->pen->id, 'quantity' => '1']])->assertSessionHasNoErrors();
    expect(DB::table('stock_movements')->where('kind', 'issue')->value('value'))->toBe(-3_333);
    bk([['product_id' => $this->pen->id, 'quantity' => '2']])->assertSessionHasNoErrors();
    expect(DB::table('stock_movements')->where('kind', 'issue')->orderByDesc('id')->value('value'))->toBe(-6_667)
        ->and(StockChecks::balance($this->company, $this->pen)->quantity)->toBe('0.000')
        ->and(StockChecks::balance($this->company, $this->pen)->value)->toBe(0);
    StockChecks::ledgerBalanced();
})->group('T-STK-04');

test('every reason is accepted with what it needs and refused without it', function () {
    StockChecks::stock($this->company, $this->pen, '50', 1_000);
    $line = [['product_id' => $this->pen->id, 'quantity' => '1']];

    foreach (['own_use', 'damaged', 'lost', 'sample'] as $reason) {
        bk($line, ['reason' => $reason])->assertSessionHasNoErrors();
    }
    expect(StockRecord::query()->where('type', 'issue')->orderBy('id')->pluck('reason')->all())->toBe(['own_use', 'damaged', 'lost', 'sample']);

    bk($line, ['reason' => null])->assertSessionHasErrors(['reason' => 'Pilih alasan pengeluaran.']);
    bk($line, ['reason' => 'gift'])->assertSessionHasErrors('reason');
    bk($line, ['reason' => 'other'])->assertSessionHasErrors(['note' => 'Isi catatan untuk alasan Lainnya.']);
    bk($line, ['reason' => 'other', 'note' => '   '])->assertSessionHasErrors('note');
    bk($line, ['reason' => 'project'])->assertSessionHasErrors(['project_id' => 'Pilih proyek untuk alasan Untuk proyek.']);
    bk($line, ['reason' => 'own_use', 'project_id' => $this->project->id])->assertSessionHasErrors('project_id');
    expect(StockRecord::query()->where('type', 'issue')->count())->toBe(4);

    bk($line, ['reason' => 'other', 'note' => 'Dipakai untuk pameran kantor'])->assertSessionHasNoErrors();
    $other = StockRecord::query()->where('reason', 'other')->sole();
    expect($other->note)->toBe('Dipakai untuk pameran kantor')->and($other->number)->toBe('BK-C001-2026-0005');
})->group('T-STK-04');

test('an issue for a project needs a running project of the same company and counts as project cost, net of cancellation', function () {
    StockChecks::stock($this->company, $this->paper, '10', 50_000);
    $line = [['product_id' => $this->paper->id, 'quantity' => '3']];

    $otherCompany = Company::factory()->create(['code' => 'C002']);
    $foreign = Project::factory()->for($otherCompany)->active()->create();
    $quotation = Project::factory()->for($this->company)->create(['status' => 'quotation']);
    $cancelled = Project::factory()->for($this->company)->active()->create();
    $cancelled->forceFill(['status' => 'cancelled', 'cancel_reason' => 'Dibatalkan oleh klien', 'cancelled_at' => now()])->save();
    bk($line, ['reason' => 'project', 'project_id' => $foreign->id])->assertSessionHasErrors(['project_id' => 'Proyek tidak ditemukan.']);
    bk($line, ['reason' => 'project', 'project_id' => 999_999])->assertSessionHasErrors('project_id');
    bk($line, ['reason' => 'project', 'project_id' => $quotation->id])->assertSessionHasErrors(['project_id' => 'Proyek ini tidak sedang Berjalan.']);
    bk($line, ['reason' => 'project', 'project_id' => $cancelled->id])->assertSessionHasErrors('project_id');
    expect(StockRecord::query()->where('type', 'issue')->count())->toBe(0)->and(StockChecks::projectIssueCost($this->project->id))->toBe(0);

    bk($line, ['reason' => 'project', 'project_id' => $this->project->id])->assertSessionHasNoErrors();
    $record = StockRecord::query()->where('type', 'issue')->sole();
    expect($record->project_id)->toBe($this->project->id)->and($record->reason)->toBe('project')
        ->and(DB::table('stock_movements')->where('kind', 'issue')->value('project_id'))->toBe($this->project->id)
        ->and(StockChecks::projectIssueCost($this->project->id))->toBe(150_000);
    // Without the reason nothing is cost of any project.
    bk($line, ['reason' => 'damaged'])->assertSessionHasNoErrors();
    expect(StockChecks::projectIssueCost($this->project->id))->toBe(150_000);

    $this->post("/stock/records/{$record->id}/cancel", ['reason' => 'Salah pilih proyek'])->assertSessionHasNoErrors();
    expect(StockChecks::projectIssueCost($this->project->id))->toBe(0)
        ->and(DB::table('stock_movements')->where('kind', 'issue_cancel')->value('project_id'))->toBe($this->project->id);
    StockChecks::ledgerBalanced();
})->group('T-STK-04');

test('quantities, duplicates, products and the date are checked, and nothing is stored on a refusal', function () {
    StockChecks::stock($this->company, $this->pen, '10', 1_000);
    $untracked = Product::factory()->create(['name' => 'Map Plastik', 'kind' => 'goods', 'track_stock' => false]);
    $service = Product::factory()->service()->create(['name' => 'Jasa Pasang']);
    $inactive = Product::factory()->create(['name' => 'Spidol Lama', 'kind' => 'goods', 'track_stock' => true, 'is_active' => false]);

    bk([])->assertSessionHasErrors(['lines' => 'Pilih alasan dan barang yang dikeluarkan.']);
    bk([['product_id' => $this->pen->id, 'quantity' => '0']])->assertSessionHasErrors('lines.0.quantity');
    bk([['product_id' => $this->pen->id, 'quantity' => '-1']])->assertSessionHasErrors('lines.0.quantity');
    bk([['product_id' => $this->pen->id, 'quantity' => '1,5']])->assertSessionHasErrors('lines.0.quantity');
    bk([['product_id' => $this->pen->id, 'quantity' => '1.2345']])->assertSessionHasErrors('lines.0.quantity');
    bk([['product_id' => $this->pen->id, 'quantity' => '1'], ['product_id' => $this->pen->id, 'quantity' => '2']])->assertSessionHasErrors('lines.1.product_id');
    bk([['product_id' => $untracked->id, 'quantity' => '1']])->assertSessionHasErrors(['lines.0.product_id' => 'Map Plastik tidak dilacak stoknya.']);
    bk([['product_id' => $service->id, 'quantity' => '1']])->assertSessionHasErrors(['lines.0.product_id' => 'Jasa Pasang adalah jasa, bukan barang stok.']);
    bk([['product_id' => $inactive->id, 'quantity' => '1']])->assertSessionHasErrors(['lines.0.product_id' => 'Spidol Lama nonaktif.']);
    bk([['product_id' => 999_999, 'quantity' => '1']])->assertSessionHasErrors('lines.0.product_id');
    bk([['product_id' => $this->pen->id, 'quantity' => '1']], ['record_date' => '2026-06-11'])->assertSessionHasErrors('record_date');
    bk([['product_id' => $this->pen->id, 'quantity' => '1']], ['record_date' => '10-06-2026'])->assertSessionHasErrors('record_date');
    bk([['product_id' => $this->pen->id, 'quantity' => '1']], ['client_uuid' => 'not-a-uuid'])->assertSessionHasErrors('client_uuid');

    expect(StockRecord::query()->where('type', 'issue')->count())->toBe(0)->and(StockChecks::balance($this->company, $this->pen)->quantity)->toBe('10.000');
    // 3 decimals are kept exactly.
    bk([['product_id' => $this->pen->id, 'quantity' => '0.125']])->assertSessionHasNoErrors();
    expect(StockChecks::balance($this->company, $this->pen)->quantity)->toBe('9.875');
})->group('T-STK-04');

test('a repeated client_uuid stores one issue and a different payload under it is refused with 409', function () {
    StockChecks::stock($this->company, $this->pen, '10', 1_000);
    $uuid = (string) Str::uuid();
    $line = [['product_id' => $this->pen->id, 'quantity' => '2']];

    bk($line, ['client_uuid' => $uuid])->assertSessionHasNoErrors();
    bk($line, ['client_uuid' => $uuid])->assertSessionHasNoErrors()->assertSessionHas('inertia.flash_data.issueResult.record.number', 'BK-C001-2026-0001');
    expect(StockRecord::query()->where('type', 'issue')->count())->toBe(1)->and(StockChecks::balance($this->company, $this->pen)->quantity)->toBe('8.000')
        ->and(DB::table('stock_movements')->where('kind', 'issue')->count())->toBe(1);

    foreach ([
        ['lines' => [['product_id' => $this->pen->id, 'quantity' => '3']]],
        ['lines' => [['product_id' => $this->paper->id, 'quantity' => '2']]],
        ['reason' => 'lost'],
    ] as $change) {
        $this->postJson('/stock/issues', [
            'company_id' => $this->company->id, 'reason' => 'own_use', 'record_date' => '2026-06-10', 'client_uuid' => $uuid, 'lines' => $line, ...$change,
        ])->assertStatus(409)->assertJsonPath('error.code', 'IDEMPOTENCY_MISMATCH');
    }
    expect(StockRecord::query()->where('type', 'issue')->count())->toBe(1);
})->group('T-STK-04', 'T-SCAN-02');

test('stock that is not there is refused with INSUFFICIENT_STOCK while negative stock is blocked, and no number is used', function () {
    StockChecks::stock($this->company, $this->pen, '2', 1_000);

    bk([['product_id' => $this->pen->id, 'quantity' => '3']])
        ->assertRedirect()
        ->assertSessionHas('inertia.flash_data.shortages.0.product_id', $this->pen->id)
        ->assertSessionHas('inertia.flash_data.shortages.0.available', '2.000')
        ->assertSessionHas('inertia.flash_data.shortages.0.needed', '3.000')
        ->assertSessionHas('inertia.flash_data.toast.code', 'INSUFFICIENT_STOCK');
    $this->postJson('/stock/issues', [
        'company_id' => $this->company->id, 'reason' => 'own_use', 'record_date' => '2026-06-10', 'client_uuid' => (string) Str::uuid(),
        'lines' => [['product_id' => $this->pen->id, 'quantity' => '3']],
    ])->assertStatus(422)->assertJsonPath('error.code', 'INSUFFICIENT_STOCK')->assertJsonPath('error.shortages.0.available', '2.000')
        ->assertJsonPath('error.message', 'Stok tidak cukup: Pulpen Hitam tersedia 2 pcs, perlu 3 pcs.');
    // A product never received has nothing available.
    bk([['product_id' => $this->paper->id, 'quantity' => '1']])->assertSessionHas('inertia.flash_data.shortages.0.available', '0.000');

    expect(StockRecord::query()->where('type', 'issue')->count())->toBe(0)
        ->and(DB::table('number_sequences')->where('number_code', 'BK')->count())->toBe(0)
        ->and(StockChecks::balance($this->company, $this->pen)->quantity)->toBe('2.000');
    bk([['product_id' => $this->pen->id, 'quantity' => '2']])->assertSessionHasNoErrors();
    expect(StockRecord::query()->where('type', 'issue')->value('number'))->toBe('BK-C001-2026-0001');
})->group('T-STK-04', 'T-STK-03');

test('with Stok boleh minus the issue crosses zero per BR-102 and flags HPP belum lengkap', function () {
    $this->company->forceFill(['stock_negative_allowed' => true])->save();
    StockChecks::stock($this->company, $this->pen, '2', 1_000);

    bk([['product_id' => $this->pen->id, 'quantity' => '3']])->assertSessionHasNoErrors();
    $movement = DB::table('stock_movements')->where('kind', 'issue')->sole();
    // The whole balance (2 pcs, 2.000) and the last cost (1.000) for the missing piece.
    expect($movement->value)->toBe(-3_000)->and(StockChecks::balance($this->company, $this->pen)->quantity)->toBe('-1.000')
        ->and((bool) StockChecks::balance($this->company, $this->pen)->cost_incomplete)->toBeTrue();
    StockChecks::ledgerBalanced();
})->group('T-STK-04', 'T-STK-03');

test('Batalkan pengeluaran needs a reason and puts back exactly the quantity and value removed', function () {
    StockChecks::stock($this->company, $this->pen, '10', 2_000);
    bk([['product_id' => $this->pen->id, 'quantity' => '4']])->assertSessionHasNoErrors();
    $record = StockRecord::query()->where('type', 'issue')->sole();
    // The average moves after the issue: the cancellation still returns what was removed (8.000), not today's average.
    StockChecks::stock($this->company, $this->pen, '6', 4_000);
    expect(StockChecks::balance($this->company, $this->pen)->quantity)->toBe('12.000')->and(StockChecks::balance($this->company, $this->pen)->value)->toBe(36_000);

    $this->post("/stock/records/{$record->id}/cancel", ['reason' => 'pendek'])->assertSessionHasErrors('reason');
    $this->post("/stock/records/{$record->id}/cancel", [])->assertSessionHasErrors('reason');
    $this->post("/stock/records/{$record->id}/cancel", ['reason' => 'Salah input jumlah barang'])
        ->assertRedirect("/stock/records/{$record->id}")->assertSessionHas('inertia.flash_data.toast.message', "Pengeluaran {$record->number} dibatalkan.");

    $original = DB::table('stock_movements')->where('kind', 'issue')->sole();
    $reversal = DB::table('stock_movements')->where('kind', 'issue_cancel')->sole();
    expect($record->refresh()->status)->toBe('cancelled')->and($record->number)->toBe('BK-C001-2026-0001')->and($record->cancel_reason)->toBe('Salah input jumlah barang')
        ->and($reversal->quantity)->toBe('4.000')->and($reversal->value)->toBe(8_000)->and($reversal->reverses_movement_id)->toBe($original->id)
        ->and($reversal->stock_record_line_id)->toBe($original->stock_record_line_id)
        ->and(StockChecks::balance($this->company, $this->pen)->quantity)->toBe('16.000')->and(StockChecks::balance($this->company, $this->pen)->value)->toBe(44_000)
        ->and(ActivityLog::query()->where('action', 'A-STK-02')->sole()->reason)->toBe('Salah input jumlah barang');
    StockChecks::ledgerBalanced();

    // Once cancelled it cannot be cancelled again, and the ledger keeps both rows.
    $this->post("/stock/records/{$record->id}/cancel", ['reason' => 'Salah input jumlah barang'])->assertSessionHasErrors('reason');
    expect(DB::table('stock_movements')->where('kind', 'issue_cancel')->count())->toBe(1)->and(DB::table('stock_movements')->where('kind', 'issue')->count())->toBe(1);
    $this->get("/stock/records/{$record->id}")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('record.status', 'cancelled')->where('availability.A-STK-02.visible', false));
})->group('T-STK-04');

test('the number is drawn on saving, never reused after a cancellation, and runs per company and year', function () {
    StockChecks::stock($this->company, $this->pen, '20', 1_000);
    $second = Company::factory()->create(['code' => 'C002', 'legal_name' => 'CV Contoh C002']);
    StockChecks::stock($second, $this->pen, '5', 1_000);

    bk([['product_id' => $this->pen->id, 'quantity' => '1']])->assertSessionHasNoErrors();
    $first = StockRecord::query()->where('type', 'issue')->sole();
    $this->post("/stock/records/{$first->id}/cancel", ['reason' => 'Salah input jumlah barang'])->assertSessionHasNoErrors();
    bk([['product_id' => $this->pen->id, 'quantity' => '1']])->assertSessionHasNoErrors();
    StockChecks::issue($second, [['product_id' => $this->pen->id, 'quantity' => '1']])->assertSessionHasNoErrors();
    StockChecks::issue($this->company, [['product_id' => $this->pen->id, 'quantity' => '1']], ['record_date' => '2026-01-02'])->assertSessionHasNoErrors();

    expect(StockRecord::query()->where('type', 'issue')->orderBy('id')->pluck('number')->all())
        ->toBe(['BK-C001-2026-0001', 'BK-C001-2026-0002', 'BK-C002-2026-0001', 'BK-C001-2026-0003']);
})->group('T-STK-04');

test('S-46 preloads the company tracked goods with their available quantity and accepts a running project', function () {
    StockChecks::stock($this->company, $this->pen, '7', 1_000);
    Product::factory()->create(['name' => 'Map Plastik', 'kind' => 'goods', 'track_stock' => false]);
    Product::factory()->service()->create(['name' => 'Jasa Pasang']);
    Product::factory()->create(['name' => 'Spidol Lama', 'kind' => 'goods', 'track_stock' => true, 'is_active' => false]);
    $this->pen->barcodes()->create(['barcode' => '8991234567890']);

    $this->get('/stock/issues/create')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('stock/issues/create')
        ->where('company', $this->company->id)->where('project', null)->where('today', '2026-06-10')
        ->has('products', 2)->where('products.0.name', 'Kertas A4 80 g')->where('products.0.available', [])
        ->where('products.1.name', 'Pulpen Hitam')->where('products.1.available', [(string) $this->company->id => '7.000'])
        ->where('products.1.barcodes', ['8991234567890'])
        ->where('projects.0.id', $this->project->id)->where('reasons.project', 'Untuk proyek'));

    $this->get("/stock/issues/create?project={$this->project->id}")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('project', $this->project->id));
    $closed = Project::factory()->for($this->company)->active()->create();
    $closed->forceFill(['status' => 'completed'])->save();
    $this->get("/stock/issues/create?project={$closed->id}")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('project', null));
    $this->get('/stock/issues/create?project=999999')->assertNotFound();
})->group('T-STK-04', 'T-SCAN-02');

test('an issue stays inside the company scope: other companies are 404 or 422, and S-46 lists only its companies', function () {
    $other = Company::factory()->create(['code' => 'C002']);
    $foreignProject = Project::factory()->for($other)->active()->create();
    StockChecks::stock($other, $this->pen, '5', 1_000);
    StockChecks::issue($other, [['product_id' => $this->pen->id, 'quantity' => '1']])->assertSessionHasNoErrors();
    $foreignRecord = StockRecord::query()->where('company_id', $other->id)->where('type', 'issue')->sole();

    $admin = User::factory()->admin([$this->company])->create();
    $this->actingAs($admin);
    StockChecks::issue($other, [['product_id' => $this->pen->id, 'quantity' => '1']])->assertSessionHasErrors('company_id');
    $this->get("/stock/issues/create?project={$foreignProject->id}")->assertNotFound();
    $this->post("/stock/records/{$foreignRecord->id}/cancel", ['reason' => 'Salah input jumlah barang'])->assertNotFound();
    $this->get("/stock/records/{$foreignRecord->id}")->assertNotFound();
    $this->get('/stock/issues/create')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('companies.0.code', 'C001')->has('companies', 1)
        ->where('products.0.available', []));
})->group('T-STK-04');

test('an issue shows on its record with the value for purchases.manage only, in the print view and on the stock card', function () {
    StockChecks::stock($this->company, $this->pen, '10', 2_500);
    bk([['product_id' => $this->pen->id, 'quantity' => '4']], ['reason' => 'project', 'project_id' => $this->project->id])->assertSessionHasNoErrors();
    $record = StockRecord::query()->where('type', 'issue')->sole();

    $this->get("/stock/records/{$record->id}")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('stock/records/show')
        ->where('record.reason_label', 'Untuk proyek')->where('record.project.number', $this->project->number)
        ->where('lines.0.quantity', '4.000')->where('lines.0.value', 10_000)->where('availability.A-STK-02.enabled', true));
    $this->get("/stock/records/{$record->id}/print")->assertOk()->assertSee('Pengeluaran BK-C001-2026-0001')->assertSee('Untuk proyek');
    $this->get("/stock/{$this->pen->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('movements.data.1.kind_label', 'Pengeluaran')->where('movements.data.1.quantity', '-4.000')->where('movements.data.1.value', -10_000)
        ->where('movements.data.1.record.number', 'BK-C001-2026-0001')->where('movements.data.1.project.number', $this->project->number));
    $this->get('/stock/records?type=issue')->assertInertia(fn (AssertableInertia $page) => $page->where('records.meta.total', 1)->where('records.data.0.reason_label', 'Untuk proyek'));

    $admin = User::factory()->admin([$this->company])->create(['can_purchases' => false]);
    $this->actingAs($admin);
    $this->get("/stock/records/{$record->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('lines.0.value', null)->where('lines.0.unit_cost', null));
    $this->get("/stock/records/{$record->id}/print")->assertOk()->assertDontSee('Nilai');
})->group('T-STK-04', 'T-STK-01');

test('JOGJA-NEW-03 an issue of a project that is no longer running cannot be cancelled: 422, the balance and the project cost unchanged', function () {
    StockChecks::stock($this->company, $this->paper, '10', 50_000);
    bk([['product_id' => $this->paper->id, 'quantity' => '3']], ['reason' => 'project', 'project_id' => $this->project->id])->assertSessionHasNoErrors();
    $record = StockRecord::query()->where('type', 'issue')->sole();
    $this->project->forceFill(['status' => 'cancelled', 'cancel_reason' => 'Dibatalkan oleh klien', 'cancelled_at' => now()])->save();
    $balance = DB::table('stock_balances')->where('company_id', $this->company->id)->where('product_id', $this->paper->id)->first();

    $this->get("/stock/records/{$record->id}")->assertOk()->assertInertia(fn ($page) => $page
        ->where('availability.A-STK-02.visible', true)->where('availability.A-STK-02.enabled', false)
        ->where('availability.A-STK-02.reason', 'Proyek ini tidak sedang Berjalan.'));
    $this->post("/stock/records/{$record->id}/cancel", ['reason' => 'Salah pilih proyek'])
        ->assertSessionHasErrors(['reason' => 'Proyek ini tidak sedang Berjalan.']);

    expect($record->refresh()->status)->toBe('posted')
        ->and(DB::table('stock_movements')->where('kind', 'issue_cancel')->count())->toBe(0)
        ->and(StockChecks::projectIssueCost($this->project->id))->toBe(150_000)
        ->and(DB::table('stock_balances')->where('company_id', $this->company->id)->where('product_id', $this->paper->id)->first())->toEqual($balance)
        ->and(ActivityLog::query()->where('action', 'A-STK-02')->count())->toBe(0);
})->group('T-STK-04');

test('the database refuses an issue for a project that is not running, a wrong movement sign and a movement of another project', function () {
    StockChecks::stock($this->company, $this->pen, '5', 1_000);
    $quotation = Project::factory()->for($this->company)->create(['status' => 'quotation']);
    $insert = fn (array $row) => DB::table('stock_records')->insert([
        'company_id' => $this->company->id, 'type' => 'issue', 'status' => 'posted', 'number' => 'BK-C001-2026-0099', 'period_key' => '2026', 'sequence' => 99,
        'record_date' => '2026-06-10', 'posted_at' => now(), 'client_uuid' => (string) Str::uuid(), ...$row,
    ]);
    expect(fn () => DB::transaction(fn () => $insert(['reason' => 'project', 'project_id' => $quotation->id])))->toThrow(QueryException::class);
    $foreign = Project::factory()->for(Company::factory()->create(['code' => 'C002']))->active()->create();
    expect(fn () => DB::transaction(fn () => $insert(['reason' => 'project', 'project_id' => $foreign->id])))->toThrow(QueryException::class);
    DB::transaction(fn () => $insert(['reason' => 'project', 'project_id' => $this->project->id]));
    expect(StockRecord::query()->where('number', 'BK-C001-2026-0099')->exists())->toBeTrue();

    // A movement has the sign of its kind.
    bk([['product_id' => $this->pen->id, 'quantity' => '1']])->assertSessionHasNoErrors();
    $lineId = DB::table('stock_record_lines')->where('stock_record_id', StockRecord::query()->where('type', 'issue')->whereNull('project_id')->where('number', 'BK-C001-2026-0001')->value('id'))->value('id');
    $move = fn (string $kind, string $quantity, ?int $project = null) => DB::table('stock_movements')->insert([
        'company_id' => $this->company->id, 'product_id' => $this->pen->id, 'occurred_at' => now(), 'business_date' => '2026-06-10',
        'kind' => $kind, 'quantity' => $quantity, 'value' => 0, 'stock_record_line_id' => $lineId, 'project_id' => $project,
    ]);
    expect(fn () => DB::transaction(fn () => $move('issue', '1.000')))->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => $move('issue_cancel', '-1.000')))->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => $move('receipt', '-1.000')))->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => $move('issue', '-1.000', $this->project->id)))->toThrow(QueryException::class);
    DB::transaction(fn () => $move('count', '-1.000'));
    DB::transaction(fn () => $move('count', '1.000'));
})->group('T-STK-04');

test('DEF-009: a project with a posted issue keeps its company instead of failing', function () {
    $other = Company::factory()->create(['code' => 'C002']);
    StockChecks::stock($this->company, $this->paper, '10', 50_000);
    bk([['product_id' => $this->paper->id, 'quantity' => '3']], ['reason' => 'project', 'project_id' => $this->project->id])->assertSessionHasNoErrors();

    $this->patch("/projects/{$this->project->id}", ['company_id' => $other->id, 'client_id' => $this->project->client_id,
        'title' => $this->project->title, 'channel' => 'reguler', 'version' => $this->project->fresh()->version])
        ->assertSessionHasErrors(['company_id' => __('actions.A-PRJ-03.disabled_reason')]);
    expect($this->project->fresh()->company_id)->toBe($this->company->id);
})->group('T-PRJ-02');
