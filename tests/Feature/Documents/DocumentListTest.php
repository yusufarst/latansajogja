<?php

use App\Models\Document;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Support\BillingActions;
use Tests\Support\DeliveryScenario;

/*
 * T-LIST-01 for S-31 *Daftar dokumen* (A-DOC-13): the documents of every project in scope, newest document date first,
 * with filters and search validated on the server, 25 to a page and a fixed number of queries. Row numbers (T-LIST-02)
 * are drawn by the page from the meta of the result.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make('C001');
    BillingActions::prepare($this->s, 'none');
    $this->actingAs($this->s->owner);
    $this->final = BillingActions::final(['kind' => 'full']);
    $this->invoiceDocument = BillingActions::document($this->final, 'INV');
    $this->draft = $this->post("/projects/{$this->s->project->id}/documents", ['type' => 'PNW', 'client_uuid' => (string) Str::uuid()])->assertSessionHasNoErrors();
    $this->quotation = Document::query()->where('type', 'PNW')->firstOrFail();
});

test('the list shows every document with its number, state, project and client, and a download only for a non-draft', function () {
    $this->get('/documents')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('documents/index')
        ->where('documents.meta.total', 2)->where('documents.meta.current_page', 1)->where('documents.meta.last_page', 1)
        ->where('filters', ['q' => '', 'type' => '', 'status' => 'semua', 'company' => null, 'from' => '', 'to' => ''])
        // Same document date: the later record (the draft quotation) comes first.
        ->where('documents.data.0.id', $this->quotation->id)->where('documents.data.0.number', null)->where('documents.data.0.status_label', 'Draf')
        ->where('documents.data.0.download_url', null)
        ->where('documents.data.1.id', $this->invoiceDocument->id)->where('documents.data.1.type_label', 'Invoice')
        ->where('documents.data.1.number', $this->invoiceDocument->number)->where('documents.data.1.status_label', 'Final')
        ->where('documents.data.1.client', 'Dinas Contoh Kota')->where('documents.data.1.project.number', $this->s->project->number)
        ->where('documents.data.1.company.code', 'C001')->where('documents.data.1.href', "/documents/{$this->invoiceDocument->id}")
        ->where('documents.data.1.download_url', "/documents/{$this->invoiceDocument->id}/download")
        ->where('typeOptions.PNW', 'Penawaran')->where('statusOptions.void', 'Batal'));
})->group('T-LIST-01');

test('the type, status, date and search filters narrow the list and an invalid value falls back instead of failing', function () {
    $total = fn (string $query) => $this->get("/documents{$query}")->assertOk()->viewData('page')['props']['documents']['meta']['total'];
    expect($total('?type=INV'))->toBe(1)->and($total('?type=PNW'))->toBe(1)->and($total('?type=SJ'))->toBe(0)
        ->and($total('?status=draft'))->toBe(1)->and($total('?status=final'))->toBe(1)->and($total('?status=void'))->toBe(0)
        ->and($total('?from=2026-06-10&to=2026-06-10'))->toBe(2)->and($total('?from=2026-06-11'))->toBe(0)->and($total('?to=2026-06-09'))->toBe(0)
        ->and($total('?q='.urlencode($this->invoiceDocument->number)))->toBe(1)->and($total('?q=dinas+contoh'))->toBe(2)
        ->and($total('?q='.$this->s->project->number))->toBe(2)->and($total('?q=tidak-ada-sama-sekali'))->toBe(0)
        // A wildcard in the search is a plain character; an unknown type or status and a bad date are ignored.
        ->and($total('?q=%25'))->toBe(0)->and($total('?q=_'))->toBe(0)
        ->and($total('?type=ngawur'))->toBe(2)->and($total('?status=ngawur'))->toBe(2)->and($total('?from=bukan-tanggal'))->toBe(2)->and($total('?from=2026-13-45'))->toBe(2);
    $this->get('/documents?type=INV&status=final&q=dinas')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('filters.type', 'INV')->where('filters.status', 'final')->where('filters.q', 'dinas')->where('documents.meta.total', 1));
})->group('T-LIST-01');

test('the list is limited to the companies of the user and the company filter narrows, never widens', function () {
    $other = DeliveryScenario::make('C002');
    $this->actingAs($other->owner);
    $this->s = $other;
    BillingActions::prepare($other, 'none');
    BillingActions::final(['kind' => 'full']);

    $admin = User::factory()->admin($this->s->company)->create();
    $this->actingAs($admin);
    $this->get('/documents')->assertInertia(fn (AssertableInertia $page) => $page->where('documents.meta.total', 1));
    // A company outside the scope in the query changes nothing: it is ignored, never widened.
    $this->get('/documents?company='.DB::table('companies')->where('code', 'C001')->value('id'))->assertInertia(fn (AssertableInertia $page) => $page->where('documents.meta.total', 1)->where('filters.company', null));

    $this->actingAs($other->owner);
    $this->get('/documents')->assertInertia(fn (AssertableInertia $page) => $page->where('documents.meta.total', 3));
    $this->get('/documents?company='.$other->company->id)->assertInertia(fn (AssertableInertia $page) => $page->where('documents.meta.total', 1)->where('filters.company', $other->company->id));
    $this->put('/preferences/company-filter', ['company' => (string) $other->company->id])->assertRedirect();
    $this->get('/documents')->assertInertia(fn (AssertableInertia $page) => $page->where('documents.meta.total', 1)->where('filters.company', null));
    $this->get('/documents?company='.DB::table('companies')->where('code', 'C001')->value('id'))->assertInertia(fn (AssertableInertia $page) => $page->where('documents.meta.total', 2));
})->group('T-LIST-01');

test('the list pages by 25 in a fixed number of queries', function () {
    foreach (range(1, 30) as $i) {
        // Voided copies of the invoice: each needs its own number, sequence and lineage, and a reason for being void.
        $copy = (array) DB::table('documents')->where('id', $this->invoiceDocument->id)->first();
        unset($copy['id']);
        $copy = array_merge($copy, [
            'status' => 'void', 'void_reason' => 'Salinan uji untuk halaman daftar.', 'voided_at' => now(), 'voided_by' => $this->s->owner->id,
            'number' => "COPY/{$i}", 'sequence' => 1000 + $i, 'client_uuid' => (string) Str::uuid(),
            'finalize_uuid' => (string) Str::uuid(), 'lineage_id' => (string) Str::uuid(),
        ]);
        DB::table('documents')->insert($copy);
    }
    $this->get('/documents')->assertInertia(fn (AssertableInertia $page) => $page->where('documents.meta.total', 32)->where('documents.meta.last_page', 2)
        ->has('documents.data', 25)->where('documents.meta.from', 1)->where('documents.meta.to', 25));
    $this->get('/documents?page=2')->assertInertia(fn (AssertableInertia $page) => $page->has('documents.data', 7)->where('documents.meta.from', 26)->where('documents.meta.to', 32));

    $queries = function (string $url): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($url)->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };
    expect($queries('/documents?page=2'))->toBe($queries('/documents'));
})->group('T-LIST-01');

test('a guest is sent to sign in', function () {
    auth()->logout();
    $this->get('/documents')->assertRedirect('/login');
})->group('T-LIST-01');
