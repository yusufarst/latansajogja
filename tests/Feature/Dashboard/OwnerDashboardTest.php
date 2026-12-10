<?php

use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Support\BillingActions;
use Tests\Support\DeliveryScenario;

/*
 * T-DASH-01 the Owner's Beranda (A-DASH-01, A-DASH-02): four figures from their one source each, with their comparison
 * baselines, bounded by the companies in scope and by the company filter. Dates are fixed: today is 2026-06-10.
 *
 * Facts: the project (Rp 22.400.000 with PPN) was ordered on 1 May; a second one on 5 June. Termin invoices of 25% are
 * Rp 5.600.000 each. A: issued and billed 5 May, due 20 May, Rp 1.000.000 received on 10 May. B: issued and billed 8 June,
 * due 8 July, Rp 2.000.000 received on 8 June. C: issued on 8 June, not yet billed.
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

test('T-DASH-01 the four figures come from their sources with the comparison of the previous span', function () {
    $this->get('/dashboard')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('dashboard')
        ->where('composition', 'owner')->where('period.key', 'bulan')->where('period.from', '2026-06-01')->where('period.to', '2026-06-10')
        ->where('period.previous_from', '2026-05-01')->where('period.previous_to', '2026-05-10')
        // Proyek berjalan today with Nilai proyek (22.400.000 + 3.000.000), and at 1 June: only the project ordered on 1 May.
        ->where('figures.running.count', 2)->where('figures.running.value', 25_400_000)
        ->where('figures.running.baseline_count', 1)->where('figures.running.baseline_value', 22_400_000)
        // Nilai ditagih: B and C issued in June against A issued in 1–10 May.
        ->where('figures.invoiced.amount', 11_200_000)->where('figures.invoiced.previous', 5_600_000)
        // Uang masuk: cash of active payments by payment date.
        ->where('figures.collected.amount', 2_000_000)->where('figures.collected.previous', 1_000_000)
        // Piutang today: A (4.600.000, overdue since 20 May) and B (3.600.000); C is not billed so it is not Piutang.
        ->where('figures.receivable.amount', 8_200_000)->where('figures.receivable.overdue', 4_600_000)->where('figures.receivable.overdue_count', 1)
        // Piutang at 1 June: A billed 5 May less the cash received on 10 May.
        ->where('figures.receivable.baseline', 4_600_000));
})->group('T-DASH-01');

test('T-DASH-01 the figures match the invoice list and its ageing, never a second definition', function () {
    $ageing = $this->get('/invoices')->viewData('page')['props']['ageing'];
    $figures = $this->get('/dashboard')->viewData('page')['props']['figures'];
    expect($figures['receivable']['amount'])->toBe($ageing['piutang'])->and($figures['receivable']['overdue'])->toBe($ageing['overdue']);
    $attention = collect($this->get('/dashboard')->viewData('page')['props']['attention'])->keyBy('key');
    expect($attention['ready_to_bill']['amount'])->toBe($ageing['unbilled'])->and($attention['overdue']['amount'])->toBe($ageing['overdue']);
})->group('T-DASH-01');

test('T-DASH-01 the quarter and the year change the span, and an unknown period means the month', function () {
    // Same figures at quarter and year level: everything happened in Q2 and in 2026; nothing in the previous spans.
    $this->get('/dashboard?periode=kuartal')->assertInertia(fn (AssertableInertia $page) => $page->where('period.key', 'kuartal')
        ->where('period.from', '2026-04-01')->where('figures.invoiced.amount', 16_800_000)->where('figures.invoiced.previous', 0)
        ->where('figures.collected.amount', 3_000_000)->where('figures.receivable.baseline', 0));
    $this->get('/dashboard?periode=tahun')->assertInertia(fn (AssertableInertia $page) => $page->where('period.key', 'tahun')->where('period.previous_from', '2025-01-01')
        ->where('figures.invoiced.amount', 16_800_000)->where('figures.running.baseline_count', 0));
    $this->get('/dashboard?periode=minggu')->assertInertia(fn (AssertableInertia $page) => $page->where('period.key', 'bulan'));
})->group('T-DASH-01');

test('T-DASH-01 the chart has twelve months of the current year and its months add up to the figures', function () {
    $chart = $this->get('/dashboard?periode=tahun')->viewData('page')['props']['chart'];
    expect($chart['year'])->toBe(2026)->and($chart['months'])->toHaveCount(12)
        ->and(array_sum(array_column($chart['months'], 'invoiced')))->toBe(16_800_000)
        ->and(array_sum(array_column($chart['months'], 'collected')))->toBe(3_000_000)
        ->and($chart['months'][4])->toMatchArray(['month' => '2026-05', 'invoiced' => 5_600_000, 'collected' => 1_000_000, 'open' => false])
        ->and($chart['months'][5])->toMatchArray(['month' => '2026-06', 'invoiced' => 11_200_000, 'collected' => 2_000_000, 'open' => true]);
})->group('T-DASH-01');

test('T-DASH-01 Perlu perhatian lists only what has something behind it, each with its list', function () {
    $lines = collect($this->get('/dashboard')->viewData('page')['props']['attention'])->keyBy('key');
    expect($lines->keys()->all())->toBe(['overdue', 'ready_to_bill'])
        ->and($lines['overdue'])->toMatchArray(['count' => 1, 'amount' => 4_600_000, 'text' => '1 tagihan terlambat', 'href' => '/invoices?overdue=terlambat'])
        ->and($lines['ready_to_bill'])->toMatchArray(['count' => 1, 'amount' => 5_600_000, 'href' => '/invoices?billing=belum']);
})->group('T-DASH-01');

test('T-DASH-01 a void invoice and a voided payment leave every figure', function () {
    $payment = BillingActions::lastPayment();
    $this->post("/payments/{$payment->id}/void", ['reason' => 'Salah catat jumlah uang masuk'])->assertSessionHasNoErrors();
    $this->post('/documents/'.BillingActions::document($this->c, 'INV')->id.'/void', ['reason' => 'Dibatalkan karena salah nilai tagihan'])->assertSessionHasNoErrors();
    expect($this->c->fresh()->status)->toBe('void');
    $this->get('/dashboard')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('figures.collected.amount', 0)->where('figures.invoiced.amount', 5_600_000)->where('figures.receivable.amount', 10_200_000));
})->group('T-DASH-01');

test('T-DASH-01 the figures cover only the companies in scope and the company filter narrows them, never widens', function () {
    $other = DeliveryScenario::make('C002');
    BillingActions::prepare($other, 'none');
    $this->actingAs($other->owner);
    $this->s = $other;
    $final = BillingActions::final(['kind' => 'termin', 'termin_percent' => '50']);
    BillingActions::mark($final, ['billed_date' => '2026-06-09', 'due_date' => '2026-06-20'])->assertSessionHasNoErrors();

    // The owner holds every company: all of them are added up, and the table has a row per company that sums to the strip.
    $all = $this->get('/dashboard')->viewData('page')['props'];
    expect($all['figures']['invoiced']['amount'])->toBe(11_200_000 + 10_000_000)->and($all['scope']['all'])->toBeTrue()
        ->and(array_sum(array_column($all['per_company'], 'invoiced')))->toBe($all['figures']['invoiced']['amount'])
        ->and(array_sum(array_column($all['per_company'], 'receivable')))->toBe($all['figures']['receivable']['amount'])
        ->and(array_sum(array_column($all['per_company'], 'running')))->toBe($all['figures']['running']['count']);

    // A company filter narrows Beranda to one company, and it is the stored preference of the user.
    $this->put('/preferences/company-filter', ['company' => (string) $this->s->company->id])->assertRedirect();
    $this->get('/dashboard')->assertInertia(fn (AssertableInertia $page) => $page->where('scope.all', false)->where('scope.company.code', 'C002')
        ->where('figures.invoiced.amount', 10_000_000)->where('per_company', [])
        // The shell's own list of companies is a shared prop the page must never replace: the switcher needs every company in scope.
        ->has('companies', 2)->where('companies.0.legal_name', fn ($name) => is_string($name) && $name !== ''));
    $this->put('/preferences/company-filter', ['company' => 'all'])->assertRedirect();
    $this->get('/dashboard')->assertInertia(fn (AssertableInertia $page) => $page->where('scope.all', true)->where('figures.invoiced.amount', 21_200_000));
})->group('T-DASH-01');

test('T-DASH-01 the setup checklist lists a company until its five steps are done and an empty company says so', function () {
    $props = $this->get('/dashboard')->viewData('page')['props'];
    expect($props['empty'])->toBeFalse()->and($props['checklist'])->toHaveCount(1)
        ->and(array_column($props['checklist'][0]['steps'], 'key'))->toBe(['identity', 'bank', 'signatory', 'tax', 'texts'])
        ->and(collect($props['checklist'][0]['steps'])->keyBy('key')['bank']['done'])->toBeTrue()
        ->and(collect($props['checklist'][0]['steps'])->keyBy('key')['identity']['done'])->toBeFalse();
    $this->s->company->forceFill(['logo_sha256' => str_repeat('a', 64), 'payment_terms_text' => 'Pembayaran dalam 30 hari.'])->save();
    expect($this->get('/dashboard')->viewData('page')['props']['checklist'])->toBe([]);
})->group('T-DASH-01');
