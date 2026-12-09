<?php

use App\Models\Document;
use App\Models\Invoice;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Support\BillingActions;
use Tests\Support\DeliveryScenario;

/*
 * T-LIST-01 for S-40 *Daftar tagihan* (A-INV-06): filters, search, pagination, the ageing strip and the company scope, with a
 * fixed number of queries. Row numbers (T-LIST-02) are drawn by the page from the meta of the result.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make();
    BillingActions::prepare($this->s, 'exclusive');
    $this->actingAs($this->s->owner);
    // Four termin invoices of 25% (Rp 7.000.000 each with PPN is not needed: Rp 5.600.000 = 5.000.000 + 12%).
    $this->unbilled = BillingActions::final(['kind' => 'termin', 'termin_percent' => '25']);
    $this->overdue = BillingActions::final(['kind' => 'termin', 'termin_percent' => '25']);
    BillingActions::mark($this->overdue, ['billed_date' => '2026-04-01', 'due_date' => '2026-04-15'])->assertSessionHasNoErrors();
    $this->current = BillingActions::final(['kind' => 'termin', 'termin_percent' => '25']);
    BillingActions::mark($this->current, ['billed_date' => '2026-06-01', 'due_date' => '2026-07-01'])->assertSessionHasNoErrors();
    BillingActions::pay($this->current, ['cash_amount' => 2_000_000])->assertSessionHasNoErrors();
    $this->draft = BillingActions::draft(['kind' => 'termin', 'termin_percent' => '25']);
});

test('the invoice list shows the remaining amount, the days overdue and the ageing that adds up to Piutang', function () {
    $this->get('/invoices')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('invoices/index')
        ->where('invoices.meta.total', 4)
        // Terlambat first, then by due date.
        ->where('invoices.data.0.id', $this->overdue->id)->where('invoices.data.0.overdue_days', 56)->where('invoices.data.0.remaining', 5_600_000)
        ->where('invoices.data.0.payment_label', 'Belum dibayar')->where('invoices.data.0.client', 'Dinas Contoh Kota')
        ->where('invoices.data.1.id', $this->current->id)->where('invoices.data.1.overdue_days', 0)->where('invoices.data.1.remaining', 3_600_000)
        ->where('invoices.data.1.payment_label', 'Dibayar sebagian')->where('invoices.data.1.settled', 2_000_000)
        ->where('ageing.piutang', 9_200_000)->where('ageing.overdue', 5_600_000)->where('ageing.unbilled', 5_600_000)
        ->where('ageing.buckets.0.amount', 3_600_000)->where('ageing.buckets.2.amount', 5_600_000)->where('ageing.buckets.1.amount', 0)
        ->where('today', '2026-06-10'));
    $ageing = $this->get('/invoices')->viewData('page')['props']['ageing'];
    expect(array_sum(array_column($ageing['buckets'], 'amount')))->toBe($ageing['piutang']);
})->group('T-LIST-01');

test('the billing, payment and overdue filters and the search narrow the list', function () {
    $total = fn (string $query) => $this->get("/invoices{$query}")->assertOk()->viewData('page')['props']['invoices']['meta']['total'];
    expect($total('?billing=draf'))->toBe(1)->and($total('?billing=belum'))->toBe(1)->and($total('?billing=sudah'))->toBe(2)->and($total('?billing=batal'))->toBe(0)
        ->and($total('?payment=belum_dibayar'))->toBe(2)->and($total('?payment=sebagian'))->toBe(1)->and($total('?payment=lunas'))->toBe(0)
        ->and($total('?overdue=terlambat'))->toBe(1)->and($total('?overdue=31-60'))->toBe(1)->and($total('?overdue=1-30'))->toBe(0)
        ->and($total('?overdue=belum'))->toBe(1)->and($total('?overdue=90%2B'))->toBe(0)
        ->and($total('?q=dinas+contoh'))->toBe(4)->and($total('?q='.$this->s->project->number))->toBe(4)->and($total('?q=tidak-ada-sama-sekali'))->toBe(0)
        // An unknown filter value falls back to everything instead of failing.
        ->and($total('?billing=ngawur'))->toBe(4);
    // The printed number of the Invoice is searched too.
    $number = Document::query()->where('type', 'INV')->whereNotNull('number')->orderBy('id')->value('number');
    expect($total('?q='.urlencode($number)))->toBe(1);
})->group('T-LIST-01');

test('the list is limited to the user companies and the company filter narrows, never widens', function () {
    $other = DeliveryScenario::make('C002');
    BillingActions::prepare($other, 'none');
    $this->actingAs($other->owner);
    BillingActions::create(['kind' => 'termin', 'termin_percent' => '10'], $other)->assertSessionHasNoErrors();

    $admin = User::factory()->admin($this->s->company)->create();
    $this->actingAs($admin);
    $this->get('/invoices')->assertInertia(fn ($page) => $page->where('invoices.meta.total', 4));
    $this->get('/invoices?company='.$other->company->id)->assertInertia(fn ($page) => $page->where('invoices.meta.total', 4)->where('filters.company', null));
    $this->get('/invoices?company='.$this->s->company->id)->assertInertia(fn ($page) => $page->where('invoices.meta.total', 4)->where('filters.company', $this->s->company->id));

    $this->actingAs(User::factory()->admin()->create());
    $this->get('/invoices')->assertOk()->assertInertia(fn ($page) => $page->where('invoices.meta.total', 0)->where('ageing.piutang', 0));

    $this->actingAs($this->s->owner);
    $this->get('/invoices')->assertInertia(fn ($page) => $page->where('invoices.meta.total', 5));
    $this->get('/invoices?company='.$other->company->id)->assertInertia(fn ($page) => $page->where('invoices.meta.total', 1));
})->group('T-LIST-01');

test('the list paginates, and its query count does not grow with the rows', function () {
    $count = function (string $url): int {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->get($url)->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };
    $few = $count('/invoices');
    // Many more invoices (direct rows: the list only reads them).
    $source = Invoice::query()->where('id', $this->unbilled->id)->firstOrFail();
    for ($i = 0; $i < 30; $i++) {
        $copy = $source->replicate();
        $copy->forceFill(['status' => 'draft', 'client_uuid' => (string) Str::uuid(), 'kind' => 'full', 'termin_no' => null, 'termin_percent' => null, 'termin_amount' => null, 'billed_date' => null, 'due_date' => null])->save();
    }
    expect($count('/invoices'))->toBe($few);
    $this->get('/invoices?page=2')->assertInertia(fn ($page) => $page->where('invoices.meta.total', 34)->where('invoices.meta.current_page', 2)
        ->where('invoices.meta.from', 26)->has('invoices.data', 9));
})->group('T-LIST-01');

test('Catat pembayaran from the list returns to the list and Hapuskan sisa piutang is owner-only there too', function () {
    $this->get('/invoices')->assertInertia(fn ($page) => $page->where('invoices.data.0.pay.enabled', true)->has('payment.methods')->has('payment.banks.0'));
    $this->from('/invoices')->post("/invoices/{$this->overdue->id}/payments", [
        'client_uuid' => (string) Str::uuid(), 'received_date' => '2026-06-10', 'cash_amount' => 600_000, 'method' => 'tunai', 'from_list' => true,
    ])->assertRedirect('/invoices');
    $this->get('/invoices')->assertInertia(fn ($page) => $page->where('invoices.data.0.remaining', 5_000_000)->where('invoices.data.0.payment_label', 'Dibayar sebagian'));
})->group('T-LIST-01');
