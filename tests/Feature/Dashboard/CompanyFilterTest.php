<?php

use App\Models\Company;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Support\BillingActions;
use Tests\Support\DeliveryScenario;
use Tests\Support\StockChecks;

/*
 * T-DASH-01 the company filter (A-DASH-02, SC-03): a personal preference of 'all' or one company in scope. Lists and Beranda
 * follow it, an explicit ?company= of a link wins over it, and it only ever narrows what the user may see.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->a = DeliveryScenario::make('C001');
    $this->b = DeliveryScenario::make('C002');
    foreach ([$this->a, $this->b] as $s) {
        $this->s = $s;
        $this->actingAs($s->owner);
        BillingActions::prepare($s, 'none');
        BillingActions::final(['kind' => 'full']);
        StockChecks::stock($s->company, $s->laptop, '2', 1_000_000);
    }
    $this->owner = $this->a->owner;
    $this->actingAs($this->owner);
});

test('T-DASH-01 the owner chooses all or one company, and the choice is stored with a toast and a return to the page', function () {
    $this->from('/projects?status=semua&page=3&company=999')->put('/preferences/company-filter', ['company' => (string) $this->b->company->id])
        ->assertRedirect('/projects?status=semua')->assertStatus(303);
    expect($this->owner->fresh()->company_filter_id)->toBe($this->b->company->id)
        ->and(session('inertia.flash_data.toast.message'))->toBe("Tampilan dipersempit ke C002 · {$this->b->company->legal_name}.");
    $this->get('/dashboard')->assertInertia(fn (AssertableInertia $page) => $page->where('companyFilter', $this->b->company->id));

    // A page of another host or a protocol-relative address is never followed: the user lands on Beranda.
    $this->withHeaders(['referer' => 'http://evil.example/steal'])->put('/preferences/company-filter', ['company' => 'all'])->assertRedirect('/dashboard');
    $this->withHeaders(['referer' => '//evil.example/steal'])->put('/preferences/company-filter', ['company' => 'all'])->assertRedirect('/dashboard');
    expect($this->owner->fresh()->company_filter_id)->toBeNull()->and(session('inertia.flash_data.toast.message'))->toBe('Menampilkan semua perusahaan.');
    $this->get('/dashboard')->assertInertia(fn (AssertableInertia $page) => $page->where('companyFilter', null));
    // The same company twice is the same result.
    $this->put('/preferences/company-filter', ['company' => (string) $this->a->company->id])->assertRedirect();
    $this->put('/preferences/company-filter', ['company' => (string) $this->a->company->id])->assertRedirect();
    expect($this->owner->fresh()->company_filter_id)->toBe($this->a->company->id);
})->group('T-DASH-01');

test('T-DASH-01 a company outside the scope or a malformed value is refused and the stored choice stays', function () {
    $admin = User::factory()->admin($this->a->company)->create();
    $this->actingAs($admin);
    $this->put('/preferences/company-filter', ['company' => (string) $this->a->company->id])->assertSessionHasNoErrors();
    foreach ([(string) $this->b->company->id, '0', '-1', '1e3', 'abc', '', '1; drop table users', '99999999'] as $bad) {
        $this->put('/preferences/company-filter', ['company' => $bad])->assertSessionHasErrors(['company' => 'Pilih Semua perusahaan atau salah satu perusahaan Anda.']);
    }
    $this->put('/preferences/company-filter', ['company' => [1]])->assertSessionHasErrors('company');
    $this->put('/preferences/company-filter')->assertSessionHasErrors('company');
    expect($admin->fresh()->company_filter_id)->toBe($this->a->company->id);
    // A company taken out of the scope after it was stored is ignored, never widened: the admin sees what the scope allows.
    $admin->companies()->detach($this->a->company->id);
    $admin->companies()->attach($this->b->company->id);
    $admin->forgetScope();
    $this->get('/dashboard')->assertInertia(fn (AssertableInertia $page) => $page->where('companyFilter', null));
    $this->get('/projects?status=semua')->assertInertia(fn (AssertableInertia $page) => $page->where('projects.meta.total', 1)->where('projects.data.0.company.code', 'C002'));
})->group('T-DASH-01');

test('T-DASH-01 a guest cannot set it', function () {
    auth()->logout();
    $this->put('/preferences/company-filter', ['company' => 'all'])->assertRedirect('/login');
})->group('T-DASH-01');

test('T-DASH-01 the stored choice narrows the lists and an explicit company in a link wins over it', function () {
    $totals = fn (string $url, string $key) => $this->get($url)->assertOk()->viewData('page')['props'][$key]['meta']['total'];
    $lists = ['/projects?status=semua' => 'projects', '/invoices' => 'invoices', '/documents' => 'documents', '/stock/records' => 'records'];
    foreach ($lists as $url => $key) {
        expect($totals($url, $key))->toBeGreaterThanOrEqual(2);
    }
    $before = collect($lists)->map(fn ($key, $url) => $totals($url, $key))->all();

    $this->put('/preferences/company-filter', ['company' => (string) $this->b->company->id])->assertRedirect();
    foreach ($lists as $url => $key) {
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where("{$key}.meta.total", intdiv($before[$url], 2))->where('filters.company', null));
    }
    // A link from Beranda names its company and wins; the page shows it as its own filter.
    $this->get('/invoices?company='.$this->a->company->id)->assertInertia(fn (AssertableInertia $page) => $page->where('invoices.meta.total', 1)->where('filters.company', $this->a->company->id));
    $this->get('/stock/records?company='.$this->a->company->id)->assertInertia(fn (AssertableInertia $page) => $page->where('filters.company', $this->a->company->id));
    $this->get('/stock')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('filters.company', null));
    $this->get('/purchases')->assertOk();
    $this->get('/stock/counts')->assertInertia(fn (AssertableInertia $page) => $page->where('company', $this->b->company->id));

    $this->put('/preferences/company-filter', ['company' => 'all'])->assertRedirect();
    foreach ($lists as $url => $key) {
        expect($totals($url, $key))->toBe($before[$url]);
    }
})->group('T-DASH-01');

test('T-DASH-01 a deleted company filter id never breaks a page', function () {
    $this->owner->forceFill(['company_filter_id' => null])->save();
    expect(Company::query()->count())->toBe(2);
    $this->get('/dashboard')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('companyFilter', null));
    $this->dashboardContract('/dashboard', fn ($page) => $page->where('companyFilter', null)->where('scope.all', true));
})->group('T-DASH-01');
