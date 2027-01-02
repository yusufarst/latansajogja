<?php

use App\Domain\Dashboard\Period;
use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BillingActions;
use Tests\Support\DeliveryScenario;
use Tests\Support\SchemaCheck;

/*
 * T-DASH-02 the period presets, the custom date range and the dashboard data contracts (A-DASH-01,
 * docs/DASHBOARD-DATA-CONTRACTS.md). Dates are inclusive business dates in Asia/Jakarta; timestamps are compared
 * half-open on WIB day starts. Same facts as T-DASH-01: today is 2026-06-10; invoice A (Rp 5.600.000) issued and billed
 * 5 May, due 20 May, Rp 1.000.000 received 10 May; B issued and billed 8 June, due 8 July, Rp 2.000.000 received 8 June;
 * C issued 8 June, not billed. The first project was ordered on 1 May, the second on 5 June.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-05-01 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make();
    BillingActions::prepare($this->s, 'exclusive');
    $this->actingAs($this->s->owner);

    $this->travelTo(CarbonImmutable::parse('2026-05-05 03:00:00', 'UTC'));
    $this->a = BillingActions::final(['kind' => 'termin', 'termin_percent' => '25']);
    BillingActions::mark($this->a, ['billed_date' => '2026-05-05', 'due_date' => '2026-05-20'])->assertSessionHasNoErrors();
    $this->travelTo(CarbonImmutable::parse('2026-05-10 03:00:00', 'UTC'));
    BillingActions::pay($this->a, ['cash_amount' => 1_000_000, 'received_date' => '2026-05-10'])->assertSessionHasNoErrors();

    $this->travelTo(CarbonImmutable::parse('2026-06-05 03:00:00', 'UTC'));
    $this->second = Project::factory()->for($this->s->company)->for(Client::factory()->create(['name' => 'Klien Kedua']))->active()
        ->withItems([['Jasa konsultasi', '1', 3_000_000, 'service']])->create(['title' => 'Proyek kedua']);

    $this->travelTo(CarbonImmutable::parse('2026-06-08 03:00:00', 'UTC'));
    $this->b = BillingActions::final(['kind' => 'termin', 'termin_percent' => '25']);
    BillingActions::mark($this->b, ['billed_date' => '2026-06-08', 'due_date' => '2026-07-08'])->assertSessionHasNoErrors();
    BillingActions::pay($this->b, ['cash_amount' => 2_000_000, 'received_date' => '2026-06-08'])->assertSessionHasNoErrors();
    $this->c = BillingActions::final(['kind' => 'termin', 'termin_percent' => '25']);

    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
});

function dashboardProps(string $query = ''): array
{
    return test()->dashboardContract('/dashboard'.$query);
}

test('T-DASH-02 every preset resolves to its inclusive dates and its comparison window', function () {
    $expected = [
        'hari_ini' => ['2026-06-10', '2026-06-10', '2026-06-09', '2026-06-09'],
        'kemarin' => ['2026-06-09', '2026-06-09', '2026-06-08', '2026-06-08'],
        '7_hari' => ['2026-06-04', '2026-06-10', '2026-05-28', '2026-06-03'],
        '30_hari' => ['2026-05-12', '2026-06-10', '2026-04-12', '2026-05-11'],
        'bulan' => ['2026-06-01', '2026-06-10', '2026-05-01', '2026-05-10'],
        'bulan_lalu' => ['2026-05-01', '2026-05-31', '2026-04-01', '2026-04-30'],
        'kuartal' => ['2026-04-01', '2026-06-10', '2026-01-01', '2026-03-10'],
        'tahun' => ['2026-01-01', '2026-06-10', '2025-01-01', '2025-06-10'],
        'tahun_lalu' => ['2025-01-01', '2025-12-31', '2024-01-01', '2024-12-31'],
    ];
    foreach ($expected as $key => [$from, $to, $previousFrom, $previousTo]) {
        $period = Period::resolve($key, '2026-06-10');
        expect([$period->key, $period->from, $period->to, $period->previousFrom, $period->previousTo, $period->error])
            ->toBe([$key, $from, $to, $previousFrom, $previousTo, null]);
    }
    // Month ends and leap days: the comparison moves by calendar months without overflow.
    expect(Period::resolve('bulan_lalu', '2024-03-31')->toArray())->toMatchArray(['from' => '2024-02-01', 'to' => '2024-02-29', 'previous_from' => '2024-01-01', 'previous_to' => '2024-01-31'])
        ->and(Period::resolve('bulan', '2026-03-31')->toArray())->toMatchArray(['previous_from' => '2026-02-01', 'previous_to' => '2026-02-28'])
        ->and(Period::resolve('hari_ini', '2026-01-01')->toArray())->toMatchArray(['previous_from' => '2025-12-31', 'previous_to' => '2025-12-31']);
    // The page sends every preset, the three of the current toolbar and the picker's bounds.
    $props = dashboardProps();
    expect(array_keys($props['period']['presets']))->toBe(array_keys(Period::PRESETS))
        ->and(array_keys($props['period']['options']))->toBe(['bulan', 'kuartal', 'tahun'])
        ->and($props['period']['bounds'])->toBe(['min' => '2000-01-01', 'max' => '2026-06-10', 'max_days' => 731]);
})->group('T-DASH-02');

test('T-DASH-02 the presets read the same sources as the figures, both ends included', function () {
    $figures = fn (string $q) => dashboardProps($q)['figures'];
    expect($figures('?periode=7_hari')['invoiced'])->toMatchArray(['amount' => 11_200_000, 'previous' => 0])
        ->and($figures('?periode=30_hari')['invoiced'])->toMatchArray(['amount' => 11_200_000, 'previous' => 5_600_000])
        ->and($figures('?periode=30_hari')['collected'])->toMatchArray(['amount' => 2_000_000, 'previous' => 1_000_000])
        ->and($figures('?periode=bulan_lalu')['invoiced'])->toMatchArray(['amount' => 5_600_000, 'previous' => 0])
        ->and($figures('?periode=bulan_lalu')['collected'])->toMatchArray(['amount' => 1_000_000, 'previous' => 0])
        ->and($figures('?periode=kemarin')['invoiced']['amount'])->toBe(0)
        ->and($figures('?periode=tahun_lalu')['invoiced'])->toMatchArray(['amount' => 0, 'previous' => 0]);
})->group('T-DASH-02');

test('T-DASH-02 a custom range is inclusive at both ends and compared with the window just before it', function () {
    $props = dashboardProps('?periode=kustom&dari=2026-05-05&sampai=2026-05-10');
    expect($props['period'])->toMatchArray(['key' => 'kustom', 'label' => 'Rentang tanggal', 'from' => '2026-05-05', 'to' => '2026-05-10',
        'previous_from' => '2026-04-29', 'previous_to' => '2026-05-04', 'days' => 6, 'granularity' => 'day', 'error' => null, 'requested' => null])
        ->and($props['figures']['invoiced']['amount'])->toBe(5_600_000)->and($props['figures']['collected']['amount'])->toBe(1_000_000);
    // One day off at either end drops the fact on that day.
    expect(dashboardProps('?periode=kustom&dari=2026-05-06&sampai=2026-05-10')['figures']['invoiced']['amount'])->toBe(0)
        ->and(dashboardProps('?periode=kustom&dari=2026-05-05&sampai=2026-05-09')['figures']['collected']['amount'])->toBe(0);
    // A one-day range and a range ending today are allowed.
    expect(dashboardProps('?periode=kustom&dari=2026-06-08&sampai=2026-06-08')['figures']['collected']['amount'])->toBe(2_000_000)
        ->and(dashboardProps('?periode=kustom&dari=2024-06-10&sampai=2026-06-09')['period']['days'])->toBe(730);
})->group('T-DASH-02');

test('T-DASH-02 an invalid custom range falls back to the month with a usable message and the dates asked for', function () {
    $cases = [
        '?periode=kustom' => 'Isi tanggal awal dan tanggal akhir yang valid.',
        '?periode=kustom&dari=05-05-2026&sampai=10-05-2026' => 'Isi tanggal awal dan tanggal akhir yang valid.',
        '?periode=kustom&dari=2026-02-30&sampai=2026-03-02' => 'Isi tanggal awal dan tanggal akhir yang valid.',
        '?periode=kustom&dari[]=2026-05-01&sampai=2026-05-02' => 'Isi tanggal awal dan tanggal akhir yang valid.',
        '?periode=kustom&dari=2026-05-10&sampai=2026-05-05' => 'Tanggal awal tidak boleh setelah tanggal akhir.',
        '?periode=kustom&dari=2026-06-01&sampai=2026-06-11' => 'Tanggal akhir tidak boleh setelah hari ini.',
        '?periode=kustom&dari=1999-12-31&sampai=2000-01-31' => 'Tanggal awal paling awal 01-01-2000.',
        '?periode=kustom&dari=2024-06-08&sampai=2026-06-09' => 'Rentang paling panjang 731 hari (2 tahun).',
    ];
    foreach ($cases as $query => $message) {
        $period = dashboardProps($query)['period'];
        expect($period['key'])->toBe('bulan')->and($period['from'])->toBe('2026-06-01')->and($period['error'])->toBe($message, $query);
    }
    expect(dashboardProps('?periode=kustom&dari=2026-05-10&sampai=2026-05-05')['period']['requested'])->toBe(['from' => '2026-05-10', 'to' => '2026-05-05']);
})->group('T-DASH-02');

test('T-DASH-02 the series groups by day, ISO week or month and adds up to the figures of both periods', function () {
    foreach (['?periode=7_hari' => ['day', 7], '?periode=kustom&dari=2026-03-01&sampai=2026-05-31' => ['week', 14],
        '?periode=tahun' => ['month', 6], '?periode=kuartal' => ['week', 11]] as $query => [$granularity, $buckets]) {
        $props = dashboardProps($query);
        $series = $props['series'];
        expect($series['granularity'])->toBe($granularity, $query)->and($series['current'])->toHaveCount($buckets)
            ->and(array_sum(array_column($series['current'], 'invoiced')))->toBe($props['figures']['invoiced']['amount'])
            ->and(array_sum(array_column($series['current'], 'collected')))->toBe($props['figures']['collected']['amount'])
            ->and(array_sum(array_column($series['previous'], 'invoiced')))->toBe($props['figures']['invoiced']['previous'])
            ->and(array_sum(array_column($series['previous'], 'collected')))->toBe($props['figures']['collected']['previous'])
            ->and($series['current'][0]['from'])->toBe($props['period']['from'])
            ->and(end($series['current'])['to'])->toBe($props['period']['to']);
    }
    // Weeks start on Monday and are clipped to the range: 1 March 2026 is a Sunday.
    $weeks = dashboardProps('?periode=kustom&dari=2026-03-01&sampai=2026-05-31')['series']['current'];
    expect($weeks[0])->toMatchArray(['from' => '2026-03-01', 'to' => '2026-03-01'])->and($weeks[1])->toMatchArray(['from' => '2026-03-02', 'to' => '2026-03-08']);
    // The bucket holding today is open; the ones before it are closed.
    $days = dashboardProps('?periode=7_hari')['series']['current'];
    expect($days[4])->toMatchArray(['from' => '2026-06-08', 'invoiced' => 11_200_000, 'collected' => 2_000_000, 'open' => false])
        ->and(end($days)['open'])->toBeTrue();
})->group('T-DASH-02');

test('T-DASH-02 timestamps count half-open on WIB day starts', function () {
    // 31 May 17:30 UTC is 1 June 00:30 WIB: a June order, not a May one.
    $late = Project::factory()->for($this->s->company)->for(Client::factory()->create())->active()
        ->withItems([['Jasa pemeliharaan', '1', 1_000_000, 'service']])->create();
    $late->forceFill(['order_recorded_at' => CarbonImmutable::parse('2026-05-31 17:30:00', 'UTC')])->save();
    $june = dashboardProps()['orders'];
    $may = dashboardProps('?periode=bulan_lalu')['orders'];
    expect($june['count'])->toBe(2)->and($may['count'])->toBe(1);
    // 31 May 16:59:59 UTC is still 31 May 23:59:59 WIB.
    $late->forceFill(['order_recorded_at' => CarbonImmutable::parse('2026-05-31 16:59:59', 'UTC')])->save();
    expect(dashboardProps()['orders']['count'])->toBe(1)->and(dashboardProps('?periode=bulan_lalu')['orders']['count'])->toBe(2);
})->group('T-DASH-02');

test('T-DASH-02 the aging buckets add up to Piutang and the overdue part', function () {
    $props = dashboardProps();
    $buckets = collect($props['aging']['buckets'])->keyBy('key');
    expect($buckets->keys()->all())->toBe(['belum_jatuh_tempo', '1_30', '31_60', '61_90', 'lebih_90'])
        ->and($props['aging']['total'])->toBe($props['figures']['receivable']['amount'])
        ->and($buckets['belum_jatuh_tempo'])->toMatchArray(['count' => 1, 'amount' => 3_600_000])
        ->and($buckets['1_30'])->toMatchArray(['count' => 1, 'amount' => 4_600_000])
        ->and($buckets->except('belum_jatuh_tempo')->sum('amount'))->toBe($props['figures']['receivable']['overdue']);
    // Forty days on, invoice A is 31–60 days late; B (due 8 July) is 2 days late.
    $this->travelTo(CarbonImmutable::parse('2026-07-10 03:00:00', 'UTC'));
    $later = collect(dashboardProps()['aging']['buckets'])->keyBy('key');
    expect($later['31_60']['amount'])->toBe(4_600_000)->and($later['1_30']['amount'])->toBe(3_600_000)->and($later['belum_jatuh_tempo']['amount'])->toBe(0);
})->group('T-DASH-02');

test('T-DASH-02 procurement and inventory read their tables and the per-company rows add up', function () {
    $other = DeliveryScenario::make('C002');
    $this->actingAs($this->s->owner);
    $props = dashboardProps();
    $stock = (int) DB::table('stock_balances')->where('quantity', '>', 0)->sum('value');
    expect($props['inventory']['value'])->toBe($stock)
        ->and($props['inventory']['on_hand'])->toBe(DB::table('stock_balances')->where('quantity', '>', 0)->count())
        ->and($props['procurement'])->toHaveKeys(['open_count', 'open_value', 'ordered_count', 'ordered_value', 'href'])
        ->and($props['per_company'])->toHaveCount(2)
        ->and(array_sum(array_column($props['per_company'], 'stock_value')))->toBe($props['inventory']['value'])
        ->and(array_sum(array_column($props['per_company'], 'open_purchases')))->toBe($props['procurement']['open_count'])
        ->and(array_sum(array_column($props['per_company'], 'ordered')))->toBe($props['orders']['count']);
    expect($other->company->id)->not->toBe($this->s->company->id);
})->group('T-DASH-02');

test('T-DASH-02 Admin Operasional never receives the period, the series or the owner contracts, whatever the query', function () {
    $admin = User::factory()->admin()->create();
    $admin->companies()->sync([$this->s->company->id]);
    $this->actingAs($admin);
    $html = $this->get('/dashboard')->assertOk()->getContent();
    expect(preg_match('~<script type="application/json" id="jogja-state">(.*?)</script>~s', $html, $match))->toBe(1);
    $boot = json_decode($match[1], true, 512, JSON_THROW_ON_ERROR);
    expect($boot['props']['composition'])->toBe('admin')
        ->and($boot['actor']['grants'])->toBe([(string) $this->s->company->id])
        ->and(array_column($boot['state']['companies'], 'id'))->toBe([(string) $this->s->company->id])
        ->and(array_intersect(['period', 'series', 'aging', 'orders', 'procurement', 'inventory', 'figures', 'chart'], array_keys($boot['props'])))->toBe([]);
    $this->dashboardContract('/dashboard?periode=kustom&dari=2026-05-01&sampai=2026-05-31', fn ($page) => $page
        ->where('composition', 'admin')->missing('period')->missing('series')->missing('aging')->missing('orders')
        ->missing('procurement')->missing('inventory')->missing('figures')->missing('chart'));
})->group('T-DASH-02');

test('T-DASH-02 the owner page runs a bounded number of queries, whatever the range', function () {
    $counts = [];
    foreach (['', '?periode=tahun', '?periode=kustom&dari=2024-06-11&sampai=2026-06-10'] as $query) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        dashboardProps($query);
        $counts[$query] = count(DB::getQueryLog());
        DB::disableQueryLog();
    }
    // The first request also warms per-request lookups; a two-year range of daily facts costs no more than a year.
    expect(min($counts))->toBeGreaterThan(0)
        ->and(max($counts))->toBeLessThanOrEqual(80)
        ->and($counts['?periode=kustom&dari=2024-06-11&sampai=2026-06-10'])->toBe($counts['?periode=tahun']);
})->group('T-DASH-02');

test('T-DASH-02 direct HTML stays within the same query budget without embedding duplicate figures', function () {
    $counts = [];
    foreach (['', '?periode=tahun', '?periode=kustom&dari=2024-06-11&sampai=2026-06-10'] as $query) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = $this->get('/dashboard'.$query)->assertOk();
        $counts[] = count(DB::getQueryLog());
        DB::disableQueryLog();
        expect(preg_match('~<script type="application/json" id="jogja-state">(.*?)</script>~s', $response->getContent(), $match))->toBe(1);
        $boot = json_decode($match[1], true, 512, JSON_THROW_ON_ERROR);
        expect($boot['page'])->toBe('dashboard')
            ->and($boot['state']['projects'])->not->toBeEmpty()
            ->and($boot['state']['companies'])->not->toBeEmpty()
            ->and(array_intersect(['figures', 'series', 'aging'], array_keys($boot['props'])))->toBe([]);
    }
    expect(min($counts))->toBeGreaterThan(0)
        ->and(max($counts))->toBeLessThanOrEqual(80)
        ->and($counts[2])->toBe($counts[1]);
})->group('T-DASH-02');

test('T-DASH-02 the props of both compositions and the published examples follow contracts/dashboard.schema.json', function () {
    $schema = base_path('contracts/dashboard.schema.json');
    $page = static function (string $query = ''): array {
        $props = dashboardProps($query);
        // The shared workspace is checked independently from the strict dashboard data schema.
        expect(array_keys($props['workspace']))->toBe(['active', 'company', 'recent'])
            ->and($props['workspace']['active'])->toBeNull()
            ->and($props['workspace']['recent'])->toBeArray()
            ->and($props['pinnedProjects'])->toBe([]);

        return collect($props)->except(['errors', 'name', 'auth', 'companies', 'companyFilter', 'sidebarOpen', 'workspace', 'pinnedProjects'])->all();
    };

    expect(SchemaCheck::errors($schema, $page()))->toBe([])
        ->and(SchemaCheck::errors($schema, $page('?periode=kustom&dari=2026-05-10&sampai=2026-05-05')))->toBe([])
        ->and(SchemaCheck::errors($schema, $page('?periode=tahun_lalu')))->toBe([]);
    DeliveryScenario::make('C002');
    $this->actingAs($this->s->owner);
    expect(SchemaCheck::errors($schema, $page('?periode=30_hari')))->toBe([]);

    $admin = User::factory()->admin($this->s->company)->create();
    $this->actingAs($admin);
    expect(SchemaCheck::errors($schema, $page()))->toBe([]);

    foreach (['owner', 'admin'] as $composition) {
        $example = json_decode((string) file_get_contents(base_path("docs/examples/dashboard-{$composition}.example.json")), true);
        expect(SchemaCheck::errors($schema, $example))->toBe([], $composition);
    }

    // The checker catches drift: a missing figure, an extra key and a float amount are each refused.
    $owner = json_decode((string) file_get_contents(base_path('docs/examples/dashboard-owner.example.json')), true);
    $broken = $owner;
    unset($broken['figures']['invoiced']['previous']);
    $broken['inventory']['margin'] = 0;
    $broken['aging']['total'] = 1.5;
    expect(SchemaCheck::errors($schema, $broken))->toBe(['$: matches 0 of the oneOf options, expected exactly 1']);
})->group('T-DASH-02');
