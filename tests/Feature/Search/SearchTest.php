<?php

use App\Models\Client;
use App\Models\Document;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\Project;
use App\Models\Purchase;
use App\Models\StockRecord;
use App\Models\Supplier;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\BillingActions;
use Tests\Support\DeliveryScenario;
use Tests\Support\StockChecks;

/*
 * T-SRCH-01 *Pencarian cepat* (A-SRCH-01, GET /search): grouped results of 2 to 100 characters, at most 5 a group with a
 * *Lihat semua* link, limited to the user's companies and the company filter, terms bound with their wildcards escaped,
 * an exact scanned code first. A scan finds; the route never changes anything.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make('C001');
    $this->other = DeliveryScenario::make('C002');
    $this->admin = User::factory()->admin($this->s->company)->create();
    $this->actingAs($this->s->owner);
});

/** @return array<string, array<string, mixed>> The groups of a search by key. */
function found(string $q): array
{
    $response = test()->getJson('/search?q='.urlencode($q))->assertOk();

    return collect($response->json('groups'))->keyBy('key')->all();
}

test('T-SRCH-01 a query under two characters or an empty one finds nothing and the length is limited', function () {
    $this->getJson('/search')->assertOk()->assertExactJson(['q' => '', 'groups' => []]);
    $this->getJson('/search?q=a')->assertOk()->assertExactJson(['q' => 'a', 'groups' => []]);
    $this->getJson('/search?q=+a+')->assertOk()->assertExactJson(['q' => 'a', 'groups' => []]);
    $this->getJson('/search?q='.str_repeat('a', 101))->assertUnprocessable();
    $this->getJson('/search?q[]=ab')->assertUnprocessable();
    $this->getJson('/search?q='.str_repeat('a', 100))->assertOk();
})->group('T-SRCH-01');

test('T-SRCH-01 projects, clients, suppliers and products are found by name, number or code, in the group order', function () {
    Supplier::factory()->create(['name' => 'CV Laptop Pemasok']);
    $this->s->laptop->forceFill(['code' => 'LPT-001'])->save();
    $groups = found('laptop');
    expect(array_keys($groups))->toBe(['projects', 'suppliers', 'products'])
        ->and($groups['projects']['label'])->toBe('Proyek')->and($groups['projects']['results'])->toHaveCount(2)
        ->and($groups['projects']['results'][0])->toMatchArray(['href' => "/projects/{$this->other->project->id}"])
        ->and($groups['projects']['results'][0]['title'])->toBe($this->other->project->number.' · Pengadaan Laptop Contoh')
        ->and($groups['projects']['more'])->toBeNull()
        ->and(collect($groups['products']['results'])->pluck('href')->sort()->values()->all())->toBe(["/products/{$this->s->laptop->id}", "/products/{$this->other->laptop->id}"])
        ->and($groups['products']['results'][0])->toMatchArray(['title' => 'Laptop 14 inci', 'match' => null])
        ->and($groups['suppliers']['results'][0]['title'])->toBe('CV Laptop Pemasok');

    // By client name, and by project number; the code of a product is searched too.
    expect(found('dinas contoh')['clients']['results'][0]['title'])->toBe('Dinas Contoh Kota')
        ->and(found('dinas contoh')['projects']['results'])->toHaveCount(2)
        ->and(found($this->s->project->number)['projects']['results'][0]['href'])->toBe("/projects/{$this->s->project->id}")
        ->and(found('lpt-0')['products']['results'][0]['title'])->toBe('Laptop 14 inci');
    // No match at all: no group.
    expect(found('tidak-ada-yang-cocok'))->toBe([]);
})->group('T-SRCH-01');

test('T-SRCH-01 a group shows five results and a link to the whole list when there are more', function () {
    foreach (range(1, 7) as $i) {
        Project::factory()->for($this->s->company)->for(Client::factory()->create(['name' => "Klien Seri {$i}"]))->create(['title' => "Proyek Seri {$i}"]);
        Product::factory()->create(['name' => "Barang Seri {$i}"]);
    }
    $groups = found('seri');
    expect($groups['projects']['results'])->toHaveCount(5)->and($groups['projects']['more'])->toBe(['label' => 'Lihat semua di Semua proyek', 'href' => '/projects?q=seri&status=semua'])
        ->and($groups['clients']['results'])->toHaveCount(5)->and($groups['clients']['more']['href'])->toBe('/clients?q=seri')
        ->and($groups['products']['results'])->toHaveCount(5)->and($groups['products']['more']['href'])->toBe('/products?q=seri&status=semua');
    // Exactly five is not "more".
    expect(found('seri 1')['projects']['more'])->toBeNull();
})->group('T-SRCH-01');

test('T-SRCH-01 the search term is bound: wildcards match themselves and quotes do nothing', function () {
    Project::factory()->for($this->s->company)->for(Client::factory()->create())->create(['title' => 'Diskon 50% Spesial']);
    Project::factory()->for($this->s->company)->for(Client::factory()->create())->create(['title' => 'Diskon 505 Spesial']);
    Project::factory()->for($this->s->company)->for(Client::factory()->create())->create(['title' => 'Kode_A dan KodeXA']);
    expect(collect(found('50%')['projects']['results'])->pluck('title')->all())->toHaveCount(1)
        ->and(found('50%')['projects']['results'][0]['title'])->toEndWith('Diskon 50% Spesial')
        ->and(collect(found('kode_a')['projects']['results'])->pluck('title')->all())->toHaveCount(1)
        ->and(found('%%'))->toBe([])->and(found('\\\\'))->toBe([]);
    foreach (["' or 1=1 --", '"; drop table projects; --', "%' or '1'='1", 'ab\' union select * from users where \'a\'=\'a'] as $attack) {
        expect(found($attack))->toBe([]);
    }
    expect(DB::table('projects')->count())->toBeGreaterThan(0);
})->group('T-SRCH-01');

test('T-SRCH-01 an exact barcode or product code comes first and says so, so a scan opens the product', function () {
    $named = Product::factory()->create(['name' => 'Kertas 8991234567890 bukan kode', 'code' => 'ZZ-1']);
    $scanned = Product::factory()->create(['name' => 'Spidol Hitam', 'code' => 'SPD-HTM']);
    ProductBarcode::query()->create(['product_id' => $scanned->id, 'barcode' => '8991234567890']);
    $groups = found('8991234567890');
    expect($groups['products']['results'])->toHaveCount(2)
        ->and($groups['products']['results'][0])->toMatchArray(['title' => 'Spidol Hitam', 'match' => 'barcode', 'href' => "/products/{$scanned->id}"])
        ->and($groups['products']['results'][1]['match'])->toBeNull();
    expect(found('spd-htm')['products']['results'][0])->toMatchArray(['title' => 'Spidol Hitam', 'match' => 'code'])
        ->and(found('spd-h')['products']['results'][0]['match'])->toBeNull()
        ->and($named->id)->toBeInt();
    // Only a barcode scanned exactly counts: a longer or shorter code is a plain match, never a fuzzy hit.
    expect(found('89912345678')['products']['results'][0]['match'] ?? null)->toBeNull();
})->group('T-SRCH-01');

test('T-SRCH-01 a product result carries its thumbnail only when it has a photo, and nothing is N+1', function () {
    foreach (range(1, 5) as $i) {
        $p = Product::factory()->create(['name' => "Pulpen Tinta {$i}"]);
        ProductBarcode::query()->create(['product_id' => $p->id, 'barcode' => "89900{$i}"]);
    }
    $queries = function (string $q): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        found($q);
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };
    $one = $queries('pulpen tinta 1');
    $five = $queries('pulpen tinta');
    expect($five)->toBe($one)->and(found('pulpen tinta')['products']['results'][0]['thumb_url'])->toBeNull();
})->group('T-SRCH-01');

test('T-SRCH-01 documents, invoices and stock records are found inside the company scope only', function () {
    // C001: a final invoice with its Invoice number, and a receipt of stock; C002: the same, which an admin of C001 must not see.
    BillingActions::prepare($this->s, 'none');
    $invoice = BillingActions::final(['kind' => 'full']);
    $number = BillingActions::document($invoice, 'INV')->number;
    StockChecks::stock($this->s->company, $this->s->laptop, '3', 1_000_000);
    $this->s = $this->other;
    $this->actingAs($this->other->owner);
    BillingActions::prepare($this->other, 'none');
    $otherInvoice = BillingActions::final(['kind' => 'full']);
    $otherNumber = BillingActions::document($otherInvoice, 'INV')->number;
    StockChecks::stock($this->other->company, $this->other->laptop, '3', 1_000_000);
    $receipt = StockRecord::query()->where('company_id', $this->s->company->id)->where('type', 'receipt')->firstOrFail();

    $owner = found($number);
    expect($owner['documents']['results'][0])->toMatchArray(['title' => $number, 'href' => '/documents/'.BillingActions::document($invoice, 'INV')->id])
        ->and($owner['invoices']['results'][0])->toMatchArray(['href' => "/projects/{$invoice->project_id}/billing"])
        ->and($owner['invoices']['results'][0]['title'])->toContain($number);

    $this->actingAs($this->admin);
    expect(found($number)['documents']['results'])->toHaveCount(1)
        ->and(found($otherNumber))->toBe([])
        ->and(found($this->other->project->number))->toBe([])
        ->and(found('TB-C001')['stock-records']['results'][0])->toMatchArray(['href' => '/stock/records/'.StockRecord::query()->where('company_id', $this->admin->companies()->first()->id)->value('id')])
        ->and(found('TB-C002'))->toBe([]);

    // The company filter narrows, never widens: the owner who filters to C002 no longer finds C001's.
    $this->actingAs($this->other->owner);
    $this->put('/preferences/company-filter', ['company' => (string) $this->other->company->id])->assertRedirect();
    expect(found($number))->toBe([])->and(found($otherNumber)['documents']['results'])->toHaveCount(1)->and($receipt->id)->toBeInt();
})->group('T-SRCH-01');

test('T-SRCH-01 a PO is found only with purchases.manage, like its page', function () {
    $supplier = Supplier::factory()->create(['name' => 'CV Pemasok Contoh', 'address' => 'Jl. Pemasok No. 5', 'city' => 'Sleman']);
    $product = Product::factory()->create(['name' => 'Kertas A4 80 g', 'unit' => 'rim', 'track_stock' => true]);
    $this->post('/purchases', [
        'company_id' => $this->s->company->id, 'client_uuid' => (string) Str::uuid(), 'supplier_id' => $supplier->id, 'project_id' => null,
        'tax_mode' => 'none', 'order_date' => '2026-06-09', 'po_title' => 'Surat Pesanan', 'delivery_address' => 'Gudang Contoh',
        'lines' => [['product_id' => $product->id, 'project_item_id' => null, 'name' => 'Kertas A4 80 g', 'specification' => null, 'quantity' => '10', 'unit' => 'rim', 'unit_price' => 52_000, 'into_stock' => true]],
    ])->assertSessionHasNoErrors();
    $purchase = Purchase::query()->latest('id')->firstOrFail();
    $this->post("/purchases/{$purchase->id}/ordered")->assertRedirect();
    $this->post("/purchases/{$purchase->id}/po", ['client_uuid' => (string) Str::uuid()])->assertSessionHasNoErrors();
    $po = Document::query()->where('type', 'PO')->firstOrFail();
    BillingActions::finalizeDocument($po)->assertOk();
    $number = $po->fresh()->number;

    expect(found($number)['documents']['results'][0]['title'])->toBe($number);
    $this->actingAs($this->admin);
    expect(found($number)['documents']['results'][0]['href'])->toBe("/documents/{$po->id}");
    $this->admin->forceFill(['can_purchases' => false])->save();
    $this->admin->forgetScope();
    expect(found($number))->toBe([]);
})->group('T-SRCH-01');

test('T-SRCH-01 the search needs a signed-in user and writes nothing', function () {
    auth()->logout();
    $this->getJson('/search?q=laptop')->assertUnauthorized();
    $this->actingAs($this->s->owner);
    $before = collect(['projects', 'documents', 'invoices', 'stock_records', 'stock_movements', 'activity_log', 'products', 'product_barcodes'])
        ->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all();
    found('laptop');
    found('8991234567890');
    $after = collect(array_keys($before))->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all();
    expect($after)->toBe($before);
})->group('T-SRCH-01');
