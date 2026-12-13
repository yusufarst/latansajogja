<?php

use App\Models\Client;
use App\Models\Product;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\BillingActions;
use Tests\Support\DeliveryScenario;
use Tests\Support\ReportData;
use Tests\Support\StockChecks;
use Tests\Support\Xlsx;

/*
 * T-RPT-02 *Unduh Excel* (A-RPT-04): the file holds the rows and totals the screen shows, numbers and dates are typed cells
 * and text that could be read as a formula is written as text. Today is 2026-06-10 (WIB); the books are those of ReportData.
 */

beforeEach(function () {
    $this->d = ReportData::build();
});

/** The days between the Excel epoch and a business date: the serial number of a date cell. */
function serial(string $date, string $time = '00:00'): float
{
    $day = (new DateTimeImmutable('1899-12-30'))->diff(new DateTimeImmutable($date))->days;
    [$h, $m] = array_map('intval', explode(':', $time));

    return $day + ($h * 60 + $m) / 1440;
}

/** The workbook of an export, with its response checked. @return array{0: string, 1: array<string, list<list<array<string, mixed>>>>} */
function download(string $url): array
{
    $response = test()->get($url)->assertOk();
    $bytes = $response->streamedContent();

    return [$response->headers->get('Content-Disposition'), Xlsx::typed($bytes)];
}

/** What the screen shows as the cells of a section: the header, every row, the totals row. @param array<string, mixed> $section @return list<list<mixed>> */
function expectedCells(array $section): array
{
    $cell = function (array $column, mixed $value) {
        if ($value === null || $value === '') {
            return null;
        }

        return match ($column['type']) {
            'date' => serial($value),
            'qty' => (float) $value,
            default => $value,
        };
    };
    $rows = [array_column($section['columns'], 'label')];
    foreach ($section['rows'] as $row) {
        $rows[] = array_map(fn (array $c) => $cell($c, $row[$c['key']] ?? null), $section['columns']);
    }
    if ($section['totals'] !== null) {
        $rows[] = array_map(fn (array $c, int $i) => $i === 0 ? 'Total' : $cell($c, $section['totals'][$c['key']] ?? null), $section['columns'], array_keys($section['columns']));
    }

    return $rows;
}

/** The values of the typed rows of a sheet, an empty cell as null. @return list<list<mixed>> */
function sheetValues(array $rows): array
{
    return array_map(fn (array $row) => array_map(fn (array $c) => $c['v'], $row), $rows);
}

test('T-RPT-02 the receivables file holds the rows and totals of the screen, one sheet per section', function () {
    [$disposition, $book] = download('/reports/receivables/export?tanggal=2026-06-10');
    $report = ReportData::report('/reports/receivables?tanggal=2026-06-10');

    expect($disposition)->toContain('attachment')->toContain('laporan-piutang-2026-06-10.xlsx')
        ->and(array_keys($book))->toBe(['Ringkasan', ...array_column($report['sections'], 'title')]);
    foreach ($report['sections'] as $section) {
        expect(sheetValues($book[$section['title']]))->toEqual(expectedCells($section), $section['title']);
    }
    // The totals of the file are the totals of Beranda's Piutang.
    $totals = collect($book['Rincian tagihan'])->last();
    expect($totals[0]['v'])->toBe('Total')->and(collect($totals)->pluck('v')->contains(7_583_000))->toBeTrue();
})->group('T-RPT-02');

test('T-RPT-02 the sales file equals the screen for the same filters, with Nilai ditagih, Uang masuk and Potongan on their own sheets', function () {
    $query = 'periode=kustom&dari=2026-05-01&sampai=2026-06-10&kelompok=klien';
    [$disposition, $book] = download("/reports/sales/export?{$query}");
    $report = ReportData::report("/reports/sales?{$query}");

    expect($disposition)->toContain('laporan-penjualan-2026-05-01-sd-2026-06-10.xlsx')
        ->and(array_keys($book))->toBe(['Ringkasan', 'Nilai ditagih', 'Uang masuk', 'Potongan']);
    foreach ($report['sections'] as $section) {
        expect(sheetValues($book[$section['title']]))->toEqual(expectedCells($section));
    }
    expect(collect($book['Nilai ditagih'])->last()[4]['v'])->toBe(16_800_000)->and(collect($book['Uang masuk'])->last()[2]['v'])->toBe(3_500_000);
})->group('T-RPT-02');

test('T-RPT-02 the profit and stock value files equal their screens', function () {
    $s = $this->d->s;
    StockChecks::stock($s->company, $s->laptop, '4', 6_000_000);
    $free = Product::factory()->create(['name' => 'Kertas Tanpa Harga', 'unit' => 'rim', 'kind' => 'goods', 'track_stock' => true]);
    $this->post('/stock/receipts', ['company_id' => $s->company->id, 'source' => 'opening', 'record_date' => '2026-06-09', 'client_uuid' => (string) Str::uuid(),
        'lines' => [['product_id' => $free->id, 'quantity' => '2.5']]])->assertSessionHasNoErrors();

    [$disposition, $book] = download('/reports/project-profit/export');
    $report = ReportData::report('/reports/project-profit');
    expect($disposition)->toContain('laporan-laba-proyek-2026-01-01-sd-2026-06-10.xlsx');
    foreach ($report['sections'] as $section) {
        expect(sheetValues($book[$section['title']]))->toEqual(expectedCells($section));
    }
    // The management-figure caveat travels with the file.
    expect(collect($book['Ringkasan'])->flatten(1)->pluck('v')->implode(' '))->toContain('penasihat pajak');

    [$disposition, $book] = download('/reports/stock-value/export');
    $report = ReportData::report('/reports/stock-value');
    expect($disposition)->toContain('laporan-nilai-stok-2026-06-10.xlsx');
    foreach ($report['sections'] as $section) {
        expect(sheetValues($book[$section['title']]))->toEqual(expectedCells($section));
    }
    $flags = collect($book['Nilai stok'])->flatten(1)->pluck('v');
    expect($flags->contains('HPP belum lengkap'))->toBeTrue()->and($flags->contains(24_000_000))->toBeTrue();
})->group('T-RPT-02');

test('T-RPT-02 numbers are numeric cells, dates are date cells and quantities keep their decimals', function () {
    $s = $this->d->s;
    $free = Product::factory()->create(['name' => 'Kertas Tanpa Harga', 'unit' => 'rim', 'kind' => 'goods', 'track_stock' => true]);
    $this->post('/stock/receipts', ['company_id' => $s->company->id, 'source' => 'opening', 'record_date' => '2026-06-09', 'client_uuid' => (string) Str::uuid(),
        'lines' => [['product_id' => $free->id, 'quantity' => '2.5', 'unit_cost' => 1_000]]])->assertSessionHasNoErrors();

    [, $book] = download('/reports/receivables/export');
    $row = $book['Rincian tagihan'][1];
    $columns = array_column(ReportData::section(ReportData::report('/reports/receivables'), 'invoices')['columns'], 'type', 'key');
    $index = array_flip(array_keys($columns));
    // A: due 20 May 2026, Rp 5.600.000 billed, Rp 4.600.000 left, 21 days late.
    expect($row[$index['due_date']])->toBe(['t' => 'n', 'v' => (int) serial('2026-05-20'), 'format' => 'dd-mm-yyyy'])
        ->and($row[$index['billed_date']])->toBe(['t' => 'n', 'v' => (int) serial('2026-05-05'), 'format' => 'dd-mm-yyyy'])
        ->and($row[$index['remaining']])->toBe(['t' => 'n', 'v' => 4_600_000, 'format' => '#,##0'])
        ->and($row[$index['days_past_due']]['t'])->toBe('n')->and($row[$index['days_past_due']]['v'])->toBe(21);
    // Money is never a string, and no cell of the report sheets is a formula.
    foreach (['Umur piutang', 'Per klien', 'Rincian tagihan'] as $sheet) {
        foreach ($book[$sheet] as $i => $cells) {
            foreach ($cells as $cell) {
                if ($i > 0 && is_string($cell['v']) && preg_match('/^\d[\d.]*$/', $cell['v']) === 1) {
                    throw new RuntimeException("A number was written as text on {$sheet}: {$cell['v']}");
                }
                expect($cell['t'])->not->toBe('f');
            }
        }
    }

    [, $stock] = download('/reports/stock-value/export');
    $rows = collect($stock['Nilai stok'])->skip(1);
    $quantity = $rows->first(fn ($cells) => collect($cells)->pluck('v')->contains('Kertas Tanpa Harga'));
    expect(collect($quantity)->first(fn ($c) => $c['v'] === 2.5))->toBe(['t' => 'n', 'v' => 2.5, 'format' => '#,##0.###']);

    // The summary sheet stamps the file with the moment it was made, as a WIB date-time cell.
    $stamp = collect($book['Ringkasan'])->first(fn ($cells) => ($cells[0]['v'] ?? null) === 'Dibuat pada');
    expect($stamp[1]['t'])->toBe('n')->and($stamp[1]['format'])->toBe('dd-mm-yyyy hh:mm')->and($stamp[1]['v'])->toEqualWithDelta(serial('2026-06-10', '10:00'), 0.00001);
})->group('T-RPT-02');

test('T-RPT-02 names that start with = + - or @ are written as text and never as a formula', function () {
    $evil = ['=HYPERLINK("http://example.test/x","klik")', '+62 811 0000', '-1+1', '@SUM(1+1)'];
    Client::query()->whereKey($this->d->s->project->client_id)->update(['name' => $evil[0]]);
    Client::query()->whereKey($this->d->second->client_id)->update(['name' => $evil[1]]);
    Project::query()->whereKey($this->d->s->project->id)->update(['title' => $evil[2]]);
    Project::query()->whereKey($this->d->second->id)->update(['title' => $evil[3]]);
    // A client with a formula-like name that has invoices, so every receivables sheet carries it.
    $bytesOf = fn (string $url) => test()->get($url)->assertOk()->streamedContent();

    foreach (['/reports/receivables/export', '/reports/sales/export?periode=tahun&kelompok=klien', '/reports/project-profit/export'] as $url) {
        $bytes = $bytesOf($url);
        expect(Xlsx::hasFormulas($bytes))->toBeFalse($url);
        $strings = collect(Xlsx::typed($bytes))->flatten(2)->filter(fn ($c) => $c['t'] === 's')->pluck('v');
        // Every text that could start a formula carries the apostrophe prefix; none is left bare.
        expect($strings->filter(fn ($v) => preg_match('/^[=+\-@\t\r]/', $v) === 1)->all())->toBe([], $url);
        expect(collect(Xlsx::typed($bytes))->flatten(2)->filter(fn ($c) => $c['t'] === 'f')->all())->toBe([], $url);
    }
    $profit = collect(Xlsx::typed($bytesOf('/reports/project-profit/export')))->flatten(2)->pluck('v');
    expect($profit->contains("'".$evil[0]))->toBeTrue()->and($profit->contains("'".$evil[1]))->toBeTrue()
        ->and($profit->contains("'".$evil[2]))->toBeTrue()->and($profit->contains("'".$evil[3]))->toBeTrue();
    // The screen carries the real name; only the file is guarded.
    expect(collect(ReportData::section(ReportData::report('/reports/project-profit'), 'projects')['rows'])->pluck('client')->all())->toContain($evil[0]);
})->group('T-RPT-02');

test('T-RPT-02 the export follows the filters and the scope of the screen, and answers 404 for what is no report', function () {
    $other = DeliveryScenario::make('C002');
    BillingActions::prepare($other, 'none');
    $this->actingAs($other->owner);
    $this->s = $other;
    $final = BillingActions::final(['kind' => 'termin', 'termin_percent' => '50']);
    BillingActions::mark($final, ['billed_date' => '2026-06-09', 'due_date' => '2026-06-20'])->assertSessionHasNoErrors();

    // The owner exports one company or both; an admin of C001 asking for C002 gets C001 only.
    [, $both] = download('/reports/receivables/export');
    [, $one] = download('/reports/receivables/export?company='.$other->company->id);
    expect(collect($both['Umur piutang'])->last()[2]['v'])->toBe(17_583_000)->and(collect($one['Umur piutang'])->last()[2]['v'])->toBe(10_000_000);
    $this->actingAs(User::factory()->admin($this->d->s->company)->create(['can_reports' => true]));
    [, $admin] = download('/reports/receivables/export?company='.$other->company->id);
    expect(collect($admin['Umur piutang'])->last()[2]['v'])->toBe(7_583_000);

    $this->get('/reports/ngawur/export')->assertNotFound();
    // An unknown filter value means the default, as on screen; the file is still a workbook.
    $this->get('/reports/sales/export?periode=ngawur&kelompok=ngawur')->assertOk();
    $this->actingAs($other->owner);
    $this->get('/reports/sales/export')->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    expect(DB::table('invoices')->count())->toBeGreaterThan(0);
})->group('T-RPT-02');
