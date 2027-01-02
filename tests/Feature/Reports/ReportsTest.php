<?php

use App\Domain\Dashboard\Figures;
use App\Domain\Purchases\ProjectCost;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\BillingActions;
use Tests\Support\DeliveryScenario;
use Tests\Support\OpeningReceivableActions as Oar;
use Tests\Support\ReportData;
use Tests\Support\StockChecks;

/*
 * T-RPT-01 the reports of S-60 *Laporan* (A-RPT-01, A-RPT-02, A-RPT-03, A-RPT-05): receivables with ageing, sales and cash-in,
 * project profit and stock value. Every figure is read from the one source of its financial figure (01-PRODUCT §6), so the
 * reports equal Beranda for the same data (AC-09). Today is 2026-06-10; the books are the ones of ReportData.
 */

beforeEach(function () {
    $this->d = ReportData::build();
});

/** The receivables report with the given query. @return array<string, mixed> */
function receivables(string $query = ''): array
{
    return ReportData::report('/reports/receivables'.$query);
}

/** Rows of a section reduced to the given columns, in order. @param list<string> $columns @return list<list<mixed>> */
function cells(array $report, string $section, array $columns): array
{
    return array_map(fn (array $row) => array_map(fn (string $c) => $row[$c], $columns), ReportData::section($report, $section)['rows']);
}

test('T-RPT-01 receivables lists the billed, unsettled invoices with their ageing buckets and totals per client', function () {
    $this->get('/reports/receivables')->assertOk()->assertInertia(fn ($page) => $page->component('reports/show')
        ->where('report.key', 'receivables')->where('report.title', 'Laporan piutang')->where('filters.tanggal', '2026-06-10'));
    $report = receivables();

    // A (Rp 4.600.000 left, 21 days late) and B (Rp 2.983.000 left, not due); C is not billed, so it is not Piutang.
    $ageing = ReportData::section($report, 'ageing');
    expect(cells($report, 'ageing', ['bucket', 'label', 'count', 'amount']))->toBe([
        ['belum_jatuh_tempo', 'Belum jatuh tempo', 1, 2_983_000],
        ['1_30', 'Terlambat 1–30 hari', 1, 4_600_000],
        ['31_60', 'Terlambat 31–60 hari', 0, 0],
        ['61_90', 'Terlambat 61–90 hari', 0, 0],
        ['lebih_90', 'Terlambat lebih dari 90 hari', 0, 0],
    ])->and($ageing['totals']['count'])->toBe(2)->and($ageing['totals']['amount'])->toBe(7_583_000);

    expect(cells($report, 'invoices', ['client', 'due_date', 'days_past_due', 'bucket', 'total', 'settled', 'remaining']))->toBe([
        ['Dinas Contoh Kota', '2026-05-20', 21, 'Terlambat 1–30 hari', 5_600_000, 1_000_000, 4_600_000],
        ['Dinas Contoh Kota', '2026-07-08', 0, 'Belum jatuh tempo', 5_600_000, 2_617_000, 2_983_000],
    ]);
    $invoices = ReportData::section($report, 'invoices');
    expect($invoices['totals']['remaining'])->toBe(7_583_000)->and($invoices['totals']['total'])->toBe(11_200_000);

    $clients = ReportData::section($report, 'clients');
    expect($clients['rows'])->toHaveCount(1)->and($clients['rows'][0])->toMatchArray([
        'client' => 'Dinas Contoh Kota', 'belum_jatuh_tempo' => 2_983_000, '1_30' => 4_600_000, '31_60' => 0, '61_90' => 0, 'lebih_90' => 0, 'total' => 7_583_000,
    ])->and($clients['totals']['total'])->toBe(7_583_000)->and($clients['totals']['1_30'])->toBe(4_600_000);
})->group('T-RPT-01');

test('T-RPT-01 receivables puts invoices due 0, 1, 30, 31, 60, 61, 90 and 91 days ago in the right bucket, as the invoice list does', function () {
    $other = DeliveryScenario::make('C002');
    BillingActions::prepare($other, 'none');
    $this->actingAs($other->owner);
    $this->s = $other;
    // One real invoice, due today (0 days); the others are copies of it with their own due date and an amount that names them.
    $base = BillingActions::final(['kind' => 'full']);
    BillingActions::mark($base, ['billed_date' => '2026-01-01', 'due_date' => '2026-06-10'])->assertSessionHasNoErrors();
    $days = [1 => '2026-06-09', 30 => '2026-05-11', 31 => '2026-05-10', 60 => '2026-04-11', 61 => '2026-04-10', 90 => '2026-03-12', 91 => '2026-03-11'];
    $expected = [$base->total => 'belum_jatuh_tempo'];
    $bucketOf = ['1' => '1_30', '30' => '1_30', '31' => '31_60', '60' => '31_60', '61' => '61_90', '90' => '61_90', '91' => 'lebih_90'];
    foreach ($days as $late => $due) {
        $copy = Invoice::query()->findOrFail($base->id)->replicate();
        $copy->forceFill(['client_uuid' => (string) Str::uuid(), 'due_date' => $due, 'subtotal' => $late * 100_000, 'total' => $late * 100_000, 'dpp' => null, 'ppn' => 0])->save();
        $expected[$late * 100_000] = $bucketOf[(string) $late];
    }

    $report = receivables('?company='.$other->company->id);
    $rows = collect(ReportData::section($report, 'invoices')['rows'])->keyBy('remaining');
    expect($rows)->toHaveCount(8);
    foreach ($expected as $amount => $bucket) {
        expect($rows[$amount]['bucket'])->toBe(Figures::AGING[$bucket], "Rp {$amount}");
    }
    $late = collect($days)->keys()->all();
    expect($rows->pluck('days_past_due')->sort()->values()->all())->toBe([0, ...$late]);

    // The invoice list's ageing strip of the same company, and Beranda, agree with the report bucket by bucket.
    $ageing = collect(ReportData::section($report, 'ageing')['rows'])->pluck('amount', 'bucket');
    $strip = $this->get('/invoices?company='.$other->company->id)->viewData('page')['props']['ageing'];
    expect(array_column($strip['buckets'], 'amount'))->toBe([$ageing['belum_jatuh_tempo'], $ageing['1_30'], $ageing['31_60'], $ageing['61_90'], $ageing['lebih_90']])
        ->and($strip['piutang'])->toBe(ReportData::section($report, 'ageing')['totals']['amount']);
    $beranda = Figures::aging([$other->company->id], '2026-06-10')[$other->company->id];
    foreach (array_keys(Figures::AGING) as $key) {
        expect($ageing[$key])->toBe($beranda[$key]['amount'] ?? 0, $key);
    }
})->group('T-RPT-01');

test('T-RPT-01 receivables as of an earlier date is the position of that day, and the date cannot be in the future', function () {
    // End of 31 May: A was billed and Rp 1.000.000 had come in; B did not exist yet.
    $report = receivables('?tanggal=2026-05-31');
    expect(ReportData::section($report, 'ageing')['totals']['amount'])->toBe(4_600_000)
        ->and(cells($report, 'invoices', ['days_past_due', 'bucket', 'remaining']))->toBe([[11, 'Terlambat 1–30 hari', 4_600_000]])
        ->and($report['subtitle'])->toContain('31-05-2026');

    // Beranda's Piutang baseline at the start of June is the same position.
    $baseline = $this->get('/dashboard')->viewData('page')['props']['figures']['receivable']['baseline'];
    expect($baseline)->toBe(4_600_000);

    // Before A was paid the whole invoice stood open; a future date and nonsense mean today.
    expect(ReportData::section(receivables('?tanggal=2026-05-09'), 'ageing')['totals']['amount'])->toBe(5_600_000)
        ->and(ReportData::section(receivables('?tanggal=2026-12-31'), 'ageing')['totals']['amount'])->toBe(7_583_000)
        ->and(ReportData::section(receivables('?tanggal=besok'), 'ageing')['totals']['amount'])->toBe(7_583_000);
})->group('T-RPT-01');

test('T-RPT-01 receivables narrows to a client, and a client of nobody in scope shows nothing', function () {
    $second = $this->d->second->client_id;
    $first = $this->d->s->project->client_id;
    expect(ReportData::section(receivables("?client={$first}"), 'ageing')['totals']['amount'])->toBe(7_583_000)
        ->and(ReportData::section(receivables("?client={$second}"), 'ageing')['totals']['amount'])->toBe(0)
        ->and(ReportData::section(receivables("?client={$second}"), 'invoices')['rows'])->toBe([]);
})->group('T-RPT-01');

test('T-RPT-01 sales by invoice date and cash-in by payment date are separate sections, and deductions are listed by type', function () {
    $report = ReportData::report('/reports/sales?periode=kustom&dari=2026-05-01&sampai=2026-06-10');
    expect(array_column($report['sections'], 'key'))->toBe(['invoiced', 'collected', 'deductions']);

    // Nilai ditagih: the invoice's first issue date (A on 5 May; B and C on 8 June, though C is not billed), DPP, PPN, total.
    expect(cells($report, 'invoiced', ['group', 'count', 'dpp', 'ppn', 'total']))->toBe([
        ['Mei 2026', 1, 5_000_000, 600_000, 5_600_000],
        ['Juni 2026', 2, 10_000_000, 1_200_000, 11_200_000],
    ]);
    expect(ReportData::section($report, 'invoiced')['totals'])->toMatchArray(['count' => 3, 'dpp' => 15_000_000, 'ppn' => 1_800_000, 'total' => 16_800_000]);

    // Uang masuk: cash by payment date (A on 10 May; B on 8 and 9 June), never the invoiced figure.
    expect(cells($report, 'collected', ['group', 'count', 'amount']))->toBe([['Mei 2026', 1, 1_000_000], ['Juni 2026', 2, 2_500_000]])
        ->and(ReportData::section($report, 'collected')['totals']['amount'])->toBe(3_500_000);

    // Potongan by type and payment date.
    expect(cells($report, 'deductions', ['group', 'type', 'count', 'amount']))->toBe([['Juni 2026', 'PPh 23', 1, 112_000], ['Juni 2026', 'Biaya bank/admin', 1, 5_000]])
        ->and(ReportData::section($report, 'deductions')['totals']['amount'])->toBe(117_000);

    // A shorter period moves each figure on its own date: June alone holds two of the three invoices and all deductions.
    $june = ReportData::report('/reports/sales?periode=kustom&dari=2026-06-01&sampai=2026-06-10');
    expect(ReportData::section($june, 'invoiced')['totals']['total'])->toBe(11_200_000)->and(ReportData::section($june, 'collected')['totals']['amount'])->toBe(2_500_000);
    $may = ReportData::report('/reports/sales?periode=kustom&dari=2026-05-01&sampai=2026-05-31');
    expect(ReportData::section($may, 'invoiced')['totals']['total'])->toBe(5_600_000)->and(ReportData::section($may, 'deductions')['rows'])->toBe([]);
})->group('T-RPT-01');

test('T-RPT-01 sales groups by client instead of month, and an invalid period falls back to the month', function () {
    $report = ReportData::report('/reports/sales?periode=kustom&dari=2026-05-01&sampai=2026-06-10&kelompok=klien');
    expect(cells($report, 'invoiced', ['group', 'count', 'total']))->toBe([['Dinas Contoh Kota', 3, 16_800_000]])
        ->and(cells($report, 'collected', ['group', 'amount']))->toBe([['Dinas Contoh Kota', 3_500_000]])
        ->and(cells($report, 'deductions', ['group', 'type', 'amount']))->toBe([['Dinas Contoh Kota', 'PPh 23', 112_000], ['Dinas Contoh Kota', 'Biaya bank/admin', 5_000]]);

    $this->get('/reports/sales?periode=kustom&dari=2026-06-10&sampai=2026-06-01')->assertOk()
        ->assertInertia(fn ($page) => $page->where('period.key', 'bulan')->where('period.error', 'Tanggal awal tidak boleh setelah tanggal akhir.'));
    // The default period is the month so far.
    $this->get('/reports/sales')->assertInertia(fn ($page) => $page->where('period.from', '2026-06-01')->where('period.to', '2026-06-10'));
})->group('T-RPT-01');

test('T-RPT-01 Beranda figures equal the reports for the same data (AC-09)', function () {
    $query = 'periode=kustom&dari=2026-05-01&sampai=2026-06-10';
    $figures = $this->get("/dashboard?{$query}")->viewData('page')['props'];
    $sales = ReportData::report("/reports/sales?{$query}");
    $receivables = receivables();

    expect(ReportData::section($sales, 'invoiced')['totals']['total'])->toBe($figures['figures']['invoiced']['amount'])->toBe(16_800_000)
        ->and(ReportData::section($sales, 'collected')['totals']['amount'])->toBe($figures['figures']['collected']['amount'])->toBe(3_500_000)
        ->and(ReportData::section($receivables, 'ageing')['totals']['amount'])->toBe($figures['figures']['receivable']['amount'])->toBe(7_583_000);
    $late = array_sum(array_column(array_slice(ReportData::section($receivables, 'ageing')['rows'], 1), 'amount'));
    expect($late)->toBe($figures['figures']['receivable']['overdue']);
    foreach ($figures['aging']['buckets'] as $i => $bucket) {
        $row = ReportData::section($receivables, 'ageing')['rows'][$i];
        expect([$row['bucket'], $row['count'], $row['amount']])->toBe([$bucket['key'], $bucket['count'], $bucket['amount']]);
    }
    // Figures read by the same helpers, so the strip and the report cannot drift.
    $ids = [$this->d->s->company->id];
    expect(array_sum(Figures::invoiced($ids, '2026-05-01', '2026-06-10')))->toBe(16_800_000)
        ->and(array_sum(Figures::receivable($ids)[$ids[0]]))->toBeGreaterThan(0);
})->group('T-RPT-01');

test('T-RPT-01 an opening receivable counts in Piutang and its ageing and its collections in Uang masuk and Potongan, never in Nilai ditagih (BR-76, BR-78)', function () {
    // Klien Kedua owed Rp 3.000.000 from before the app, due 1 May (40 days late today); Rp 500.000 and PPh 23 Rp 100.000 came in on 2 June.
    $opening = Oar::make(['client_id' => $this->d->second->client_id, 'legacy_reference' => 'SALDO-LAMA-7', 'effective_date' => '2026-04-01',
        'amount' => 3_000_000, 'due_date' => '2026-05-01']);
    Oar::collect($opening, ['received_date' => '2026-06-02', 'cash_amount' => 500_000, 'deduction_type' => 'pph_23', 'deduction_amount' => 100_000])
        ->assertSessionHasNoErrors();

    $report = receivables();
    expect(cells($report, 'ageing', ['bucket', 'count', 'amount']))->toBe([
        ['belum_jatuh_tempo', 1, 2_983_000], ['1_30', 1, 4_600_000], ['31_60', 1, 2_400_000], ['61_90', 0, 0], ['lebih_90', 0, 0],
    ]);
    $row = collect(ReportData::section($report, 'invoices')['rows'])->firstWhere('number', $opening->number);
    expect($row)->toMatchArray(['client' => 'Klien Kedua', 'billed_date' => '2026-04-01', 'due_date' => '2026-05-01', 'days_past_due' => 40,
        'total' => 3_000_000, 'settled' => 600_000, 'remaining' => 2_400_000, 'href' => "/opening-receivables/{$opening->id}"])
        ->and($opening->number)->toStartWith('PA-');

    // The same Piutang and Terlambat as Beranda.
    $figures = $this->get('/dashboard?periode=kustom&dari=2026-05-01&sampai=2026-06-10')->viewData('page')['props']['figures'];
    expect(ReportData::section($report, 'ageing')['totals']['amount'])->toBe($figures['receivable']['amount'])->toBe(9_983_000);

    // An earlier date: before the collection the whole balance stood; before the effective date it did not exist yet.
    expect(ReportData::section(receivables('?tanggal=2026-05-31'), 'ageing')['totals']['amount'])->toBe(4_600_000 + 3_000_000)
        ->and($this->get('/dashboard')->viewData('page')['props']['figures']['receivable']['baseline'])->toBe(4_600_000 + 3_000_000)
        ->and(collect(ReportData::section(receivables('?tanggal=2026-03-31'), 'invoices')['rows'])->pluck('number')->all())->not->toContain($opening->number);
    // The client filter reaches it; another client does not.
    expect(ReportData::section(receivables("?client={$this->d->second->client_id}"), 'ageing')['totals']['amount'])->toBe(2_400_000);

    // Sales: the cash is Uang masuk and the PPh 23 is Potongan on 2 June; Nilai ditagih is unchanged.
    $sales = ReportData::report('/reports/sales?periode=kustom&dari=2026-05-01&sampai=2026-06-10');
    expect(ReportData::section($sales, 'invoiced')['totals']['total'])->toBe(16_800_000)
        ->and(cells($sales, 'collected', ['group', 'count', 'amount']))->toBe([['Mei 2026', 1, 1_000_000], ['Juni 2026', 3, 3_000_000]])
        ->and(ReportData::section($sales, 'collected')['totals']['amount'])->toBe($figures['collected']['amount'])->toBe(4_000_000)
        ->and(cells($sales, 'deductions', ['group', 'type', 'count', 'amount']))->toBe([['Juni 2026', 'PPh 23', 2, 212_000], ['Juni 2026', 'Biaya bank/admin', 1, 5_000]]);

    // A voided opening receivable leaves every report.
    Oar::voidCollection(Oar::lastCollection())->assertSessionHasNoErrors();
    Oar::void($opening)->assertSessionHasNoErrors();
    expect(ReportData::section(receivables(), 'ageing')['totals']['amount'])->toBe(7_583_000)
        ->and(ReportData::section(ReportData::report('/reports/sales?periode=kustom&dari=2026-05-01&sampai=2026-06-10'), 'collected')['totals']['amount'])->toBe(3_500_000);
})->group('T-RPT-01', 'T-OAR-03');

test('T-RPT-01 project profit is the invoiced price without PPN less cost (BR-83) and write-offs, for the projects ordered in the period', function () {
    $report = ReportData::report('/reports/project-profit');
    $project = $this->d->s->project;
    $cost = ProjectCost::of($project);
    expect($cost['total'])->toBe(155_000);

    // The year holds both projects; the second one has no invoice, so no figure.
    expect(cells($report, 'projects', ['number', 'client', 'status', 'order_date', 'revenue', 'cost', 'write_off', 'profit']))->toBe([
        [$project->number, 'Dinas Contoh Kota', 'Berjalan', '2026-05-01', 15_000_000, 155_000, 0, 14_845_000],
        [$this->d->second->number, 'Klien Kedua', 'Berjalan', '2026-06-05', 0, 0, 0, 0],
    ]);
    expect(ReportData::section($report, 'projects')['totals'])->toMatchArray(['revenue' => 15_000_000, 'cost' => 155_000, 'write_off' => 0, 'profit' => 14_845_000]);
    $companies = ReportData::section($report, 'companies');
    expect(array_sum(array_column($companies['rows'], 'profit')))->toBe(14_845_000)
        ->and($companies['totals'])->toBe(ReportData::section($report, 'projects')['totals']);
    // Management figures until the tax adviser confirms the PPN basis (Q-04).
    expect(implode(' ', $report['notes']))->toContain('penasihat pajak')->and(implode(' ', $report['notes']))->toContain('Laba proyek');

    // The write-off of A's remaining Rp 4.600.000 is subtracted.
    $this->post("/invoices/{$this->d->a->id}/write-off", ['client_uuid' => (string) Str::uuid(), 'expected' => 4_600_000, 'reason' => 'Klien tidak dapat dihubungi lagi.'])->assertSessionHasNoErrors();
    $report = ReportData::report('/reports/project-profit');
    expect(cells($report, 'projects', ['write_off', 'profit']))->toBe([[4_600_000, 10_245_000], [0, 0]]);

    // The period picks projects by the date their client order was recorded: May holds the first, June the second.
    expect(array_column(ReportData::section(ReportData::report('/reports/project-profit?periode=kustom&dari=2026-05-01&sampai=2026-05-31'), 'projects')['rows'], 'number'))->toBe([$project->number])
        ->and(array_column(ReportData::section(ReportData::report('/reports/project-profit?periode=kustom&dari=2026-06-01&sampai=2026-06-10'), 'projects')['rows'], 'number'))->toBe([$this->d->second->number]);
    // A project without a recorded order falls back to the date it was created.
    DB::table('projects')->where('id', $this->d->second->id)->update(['status' => 'quotation', 'order_recorded_at' => null, 'created_at' => '2026-03-15 03:00:00']);
    expect(array_column(ReportData::section(ReportData::report('/reports/project-profit?periode=kustom&dari=2026-03-01&sampai=2026-03-31'), 'projects')['rows'], 'number'))->toBe([$this->d->second->number]);

    // The status filter: Berjalan holds the first project; Selesai and Batal nothing; Penawaran the second.
    $numbers = fn (string $status) => array_column(ReportData::section(ReportData::report("/reports/project-profit?periode=kustom&dari=2026-01-01&sampai=2026-06-10&status={$status}"), 'projects')['rows'], 'number');
    expect($numbers('berjalan'))->toBe([$project->number])->and($numbers('selesai'))->toBe([])->and($numbers('batal'))->toBe([])
        ->and($numbers('penawaran'))->toBe([$this->d->second->number])->and($numbers('semua'))->toHaveCount(2);
})->group('T-RPT-01');

test('T-RPT-01 project profit flags a cost that is only a lower bound (HPP belum lengkap)', function () {
    $s = $this->d->s;
    $pen = Product::factory()->create(['name' => 'Pulpen Hitam', 'unit' => 'pcs', 'kind' => 'goods', 'track_stock' => true]);
    // Goods issued to the project from an empty balance with no known cost (Stok boleh minus): valued at 0, flagged.
    $s->company->forceFill(['stock_negative_allowed' => true])->save();
    StockChecks::issue($s->company, [['product_id' => $pen->id, 'quantity' => '2']], ['reason' => 'project', 'project_id' => $s->project->id])->assertSessionHasNoErrors();
    expect(ProjectCost::of($s->project)['incomplete'])->toBeTrue();

    $report = ReportData::report('/reports/project-profit');
    $row = ReportData::section($report, 'projects')['rows'][0];
    expect(array_column(ReportData::section($report, 'companies')['rows'], 'cost_note'))->toContain('HPP belum lengkap');
    expect($row['cost'])->toBe(ProjectCost::of($s->project)['total'])->and($row['cost_note'])->toBe('HPP belum lengkap')
        ->and(implode(' ', $report['notes']))->toContain('1 proyek bertanda HPP belum lengkap');
})->group('T-RPT-01');

test('T-RPT-01 a stock balance below zero is listed apart and not added to Nilai stok', function () {
    $s = $this->d->s;
    $pen = Product::factory()->create(['name' => 'Pulpen Hitam', 'unit' => 'pcs', 'kind' => 'goods', 'track_stock' => true]);
    StockChecks::stock($s->company, $s->laptop, '4', 6_000_000);
    $s->company->forceFill(['stock_negative_allowed' => true])->save();
    StockChecks::issue($s->company, [['product_id' => $pen->id, 'quantity' => '2']])->assertSessionHasNoErrors();

    $report = ReportData::report('/reports/stock-value');
    expect(array_column($report['sections'], 'key'))->toBe(['stock', 'negative'])
        ->and(cells($report, 'stock', ['name', 'value']))->toBe([['Laptop 14 inci', 24_000_000]])
        ->and(ReportData::section($report, 'stock')['totals']['value'])->toBe(24_000_000)
        ->and(cells($report, 'negative', ['name', 'quantity', 'average', 'cost_note']))->toBe([['Pulpen Hitam', '-2.000', null, 'Stok minus']])
        ->and(ReportData::section($report, 'negative')['totals'])->toBeNull()
        ->and($this->get('/dashboard')->viewData('page')['props']['inventory']['value'])->toBe(24_000_000);
})->group('T-RPT-01');

test('T-RPT-01 the stock value report equals the balance values, with average cost and HPP belum lengkap', function () {
    $s = $this->d->s;
    $pen = Product::factory()->create(['name' => 'Pulpen Hitam', 'unit' => 'pcs', 'kind' => 'goods', 'track_stock' => true]);
    $free = Product::factory()->create(['name' => 'Kertas Tanpa Harga', 'unit' => 'rim', 'kind' => 'goods', 'track_stock' => true]);
    StockChecks::stock($s->company, $s->laptop, '4', 6_000_000);
    StockChecks::stock($s->company, $pen, '3', 2_500);
    $this->post('/stock/receipts', ['company_id' => $s->company->id, 'source' => 'opening', 'record_date' => '2026-06-09', 'client_uuid' => (string) Str::uuid(),
        'lines' => [['product_id' => $free->id, 'quantity' => '2']]])->assertSessionHasNoErrors();

    $report = ReportData::report('/reports/stock-value');
    $rows = collect(ReportData::section($report, 'stock')['rows'])->keyBy('name');
    expect($rows)->toHaveCount(3)
        ->and($rows['Laptop 14 inci'])->toMatchArray(['company' => 'C001', 'quantity' => '4.000', 'unit' => 'pcs', 'average' => 6_000_000, 'value' => 24_000_000, 'cost_note' => ''])
        ->and($rows['Pulpen Hitam'])->toMatchArray(['quantity' => '3.000', 'average' => 2_500, 'value' => 7_500, 'cost_note' => ''])
        ->and($rows['Kertas Tanpa Harga'])->toMatchArray(['quantity' => '2.000', 'value' => 0, 'cost_note' => 'HPP belum lengkap']);

    // The total is the sum of the balance values, which is what Beranda and Stok show.
    $total = ReportData::section($report, 'stock')['totals']['value'];
    expect($total)->toBe(24_007_500)->toBe((int) DB::table('stock_balances')->sum('value'))
        ->and($total)->toBe(array_sum(array_column(Figures::inventory([$s->company->id]), 'value')))
        ->and($this->get('/dashboard')->viewData('page')['props']['inventory']['value'])->toBe($total)
        ->and($this->get('/stock')->viewData('page')['props']['totalValue'])->toBe($total);
})->group('T-RPT-01');

test('T-RPT-01 every report is limited to the companies in scope, and the company filter narrows, never widens', function () {
    $other = DeliveryScenario::make('C002');
    BillingActions::prepare($other, 'none');
    $this->actingAs($other->owner);
    $this->s = $other;
    $final = BillingActions::final(['kind' => 'termin', 'termin_percent' => '50']);
    BillingActions::mark($final, ['billed_date' => '2026-06-09', 'due_date' => '2026-06-20'])->assertSessionHasNoErrors();
    StockChecks::stock($other->company, $other->laptop, '1', 1_000_000);
    $this->post("/projects/{$other->project->id}/costs", ['client_uuid' => (string) Str::uuid(), 'cost_date' => '2026-06-05', 'category' => 'pengiriman', 'description' => 'Biaya lain', 'amount' => 40_000])->assertSessionHasNoErrors();

    // The owner holds both companies; an admin of C001 only sees C001, also when asking for C002.
    expect(ReportData::section(receivables(), 'ageing')['totals']['amount'])->toBe(7_583_000 + 10_000_000);
    $admin = User::factory()->admin($this->d->s->company)->create(['can_reports' => true, 'can_profit' => true, 'can_purchases' => true]);
    $this->actingAs($admin);
    $asked = '?company='.$other->company->id;
    expect(ReportData::section(receivables(), 'ageing')['totals']['amount'])->toBe(7_583_000)
        ->and(ReportData::section(receivables($asked), 'ageing')['totals']['amount'])->toBe(7_583_000)
        ->and(ReportData::section(ReportData::report('/reports/sales?periode=tahun'.str_replace('?', '&', $asked)), 'invoiced')['totals']['total'])->toBe(16_800_000)
        ->and(ReportData::section(ReportData::report('/reports/stock-value'.$asked), 'stock')['rows'])->toBe([]);
    expect(array_column(ReportData::section(ReportData::report('/reports/project-profit'.$asked), 'projects')['rows'], 'number'))->not->toContain($other->project->number);
    $this->get('/reports/receivables'.$asked)->assertInertia(fn ($page) => $page->where('filters.company', null)->has('companies', 1));

    // The owner narrows to one company, and an admin of another company sees none of it.
    $this->actingAs($other->owner);
    expect(ReportData::section(receivables($asked), 'ageing')['totals']['amount'])->toBe(10_000_000)
        ->and(ReportData::section(ReportData::report('/reports/stock-value'.$asked), 'stock')['totals']['value'])->toBe(1_000_000);
    $this->actingAs(User::factory()->admin()->create(['can_reports' => true]));
    expect(ReportData::section(receivables(), 'ageing')['totals']['amount'])->toBe(0);
})->group('T-RPT-01');

test('T-RPT-01 the reports need reports.view, profit needs reports.profit and stock value needs purchases.manage too', function () {
    $company = $this->d->s->company;
    $make = fn (array $flags) => User::factory()->admin($company)->create(['can_purchases' => false, ...$flags]);
    $paths = ['/reports/receivables', '/reports/sales', '/reports/project-profit', '/reports/stock-value'];

    $this->actingAs($make([]));
    foreach ($paths as $path) {
        $this->get($path)->assertForbidden();
        $this->get("{$path}/export")->assertForbidden();
    }
    // The toggle alone opens receivables and sales; profit and stock value stay shut.
    $this->actingAs($make(['can_reports' => true]));
    $this->get('/reports/receivables')->assertOk();
    $this->get('/reports/sales')->assertOk();
    $this->get('/reports/project-profit')->assertForbidden();
    $this->get('/reports/stock-value')->assertForbidden();
    $this->get('/reports/project-profit/export')->assertForbidden();
    $this->get('/reports/stock-value/export')->assertForbidden();
    // Profit without the report toggle is no access to S-60 either.
    $this->actingAs($make(['can_profit' => true]));
    $this->get('/reports/project-profit')->assertForbidden();
    $this->actingAs($make(['can_reports' => true, 'can_profit' => true]));
    $this->get('/reports/project-profit')->assertOk();
    $this->get('/reports/stock-value')->assertForbidden();
    $this->actingAs($make(['can_reports' => true, 'can_purchases' => true]));
    $this->get('/reports/stock-value')->assertOk();
    $this->get('/reports/project-profit')->assertForbidden();

    $this->actingAs($this->d->s->owner);
    foreach ($paths as $path) {
        $this->get($path)->assertOk();
    }
    // Nothing else is a report, and a guest is sent to sign in.
    $this->get('/reports/ngawur')->assertNotFound();
    auth()->logout();
    $this->get('/reports/receivables')->assertRedirect('/login');
})->group('T-RPT-01');

test('T-RPT-01 the S-60 address /reports/{report} takes the Indonesian names of the reports and keeps the filters', function () {
    $this->get('/reports/piutang?tanggal=2026-05-31')->assertRedirect('/reports/receivables?tanggal=2026-05-31');
    $this->get('/reports/penjualan')->assertRedirect('/reports/sales');
    $this->get('/reports/laba-proyek?status=berjalan')->assertRedirect('/reports/project-profit?status=berjalan');
    $this->get('/reports/nilai-stok')->assertRedirect('/reports/stock-value');
    $this->get('/reports/bukan-laporan')->assertNotFound();
    // The target still decides who may read it.
    $this->actingAs(User::factory()->admin($this->d->s->company)->create(['can_reports' => true]));
    $this->get('/reports/laba-proyek')->assertRedirect('/reports/project-profit');
    $this->get('/reports/project-profit')->assertForbidden();
})->group('T-RPT-01');
