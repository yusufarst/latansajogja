<?php

use App\Models\Company;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseLine;
use App\Models\StockRecord;
use App\Models\Supplier;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\MessageBag;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Support\MatrixRecords;

/*
 * T-LBL-01 (S16, BR-108, IS-21): Cetak label (S-55) and its print view.
 *
 * The contract these tests fix for the implementation:
 *  - A-LBL-02 `GET /labels` renders the Inertia page `labels/create` with `lines` (`no`, `quantity`, `product` with `id`,
 *    `code`, `name`, `unit`, `photo_url`, `symbology` = ean13|upca|code128 and `barcode` = the value that is encoded),
 *    `source` (products|receipt|null), `record` (id, number | null), `skipped` (names of inactive products left out)
 *    and `limits` (quantity 500 per product, total 5.000 labels per print, 24 cells per A4 sheet).
 *  - A-LBL-01 `GET /labels/print?layout=a4|roll58|roll80[&start=1..24, A4 only]&items={id}:{quantity},…` renders the
 *    Blade print view. Per label one `data-test="label-cell"` element (with `data-product`), holding `.label-name`,
 *    `.label-code` (text only, no child elements), `.label-digits` for EAN-13/UPC-A and one inline `<svg>` with
 *    `data-symbology`, `data-value`, `viewBox="0 0 W H"` in module units (bars as `<rect x width height>` in those
 *    units, quiet zones inside the viewBox) and `width`/`height` in mm. A4 adds `data-test="label-sheet"` per sheet and
 *    `data-test="label-skip"` per cell of the first sheet that a partly used sheet skips.
 *  - A-DEV-03 `GET /device/test-label?layout=…` renders three sample labels in the same markup.
 *  - Printing stores nothing: no row anywhere.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->company = Company::factory()->create(['code' => 'C001', 'legal_name' => 'CV Contoh C001', 'city' => 'Yogyakarta']);
    $this->owner = User::factory()->owner()->create();
    $this->actingAs($this->owner);

    // No manufacturer barcode: Code 128 of the product code.
    $this->pen = labelProduct('P000102', 'Pulpen Hitam');
    // A valid EAN-13 (leading zero) and a valid UPC-A.
    $this->toner = labelProduct('P000103', 'Toner Printer Laser A4', ['0012345678905']);
    $this->ink = labelProduct('P000104', 'Tinta Cetak Hitam', ['036000291452']);
    // A 13-digit barcode with a wrong check digit and a non-numeric one: neither is an EAN/UPC, so Code 128 of the code.
    $this->folio = labelProduct('P000105', 'Kertas Folio', ['0012345678900', 'ZX-LAMA-1']);
    // The first barcode is not an EAN/UPC; the second is a valid EAN-13, which wins. The name needs escaping.
    $this->map = labelProduct('P000106', 'Map & Plastik <A4>', ['ZX-1', '4006381333931']);
});

/** A tracked, active product with its barcodes in the order given. */
function labelProduct(string $code, string $name, array $barcodes = [], bool $active = true): Product
{
    $product = Product::factory()->create(['code' => $code, 'name' => $name, 'unit' => 'pcs', 'kind' => 'goods', 'track_stock' => true, 'is_active' => $active]);
    foreach ($barcodes as $barcode) {
        $product->barcodes()->create(['barcode' => $barcode]);
    }

    return $product;
}

/** A posted TB record of C001 through the real action, so the lines are what S-45 stores. */
function labelReceive(array $lines, array $overrides = []): TestResponse
{
    return test()->post('/stock/receipts', [
        'company_id' => test()->company->id, 'source' => 'opening', 'record_date' => '2026-06-10',
        'client_uuid' => (string) Str::uuid(), 'lines' => $lines, ...$overrides,
    ]);
}

/** The print URL of A-LBL-01; `$items` is a list of [product or id, quantity] or the raw `items` value. */
function labelPrintUrl(string|array $items, string $layout = 'a4', ?int $start = null): string
{
    if (is_array($items)) {
        $items = implode(',', array_map(fn (array $item) => ($item[0] instanceof Product ? $item[0]->id : $item[0]).':'.$item[1], $items));
    }

    return '/labels/print?'.http_build_query(array_filter(['layout' => $layout, 'start' => $start, 'items' => $items], fn ($v) => $v !== null && $v !== ''));
}

/** Every table's row count except what changes on every request anyway, so "stores nothing" is checked everywhere. */
function labelRowCounts(): array
{
    $counts = [];
    foreach (Schema::getTableListing(schemaQualified: false) as $table) {
        if (! in_array($table, ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs'], true)) {
            $counts[$table] = DB::table($table)->count();
        }
    }

    return $counts;
}

/**
 * The default error bag the last redirect flashed. The session is stored as JSON (config/session.php), so once the
 * request has saved it the bag is held as `{default: {format, messages}}` until the next request marshals it back.
 */
function labelErrors(): MessageBag
{
    $errors = session('errors');
    if ($errors instanceof ViewErrorBag) {
        return $errors->getBag('default');
    }

    return new MessageBag(is_array($errors) ? ($errors['default']['messages'] ?? []) : []);
}

/** The value of an attribute of one opening tag, or null. */
function labelAttr(string $tag, string $name): ?string
{
    return preg_match('/\s'.preg_quote($name, '/').'\s*=\s*"([^"]*)"/i', $tag, $m) === 1 ? $m[1] : null;
}

/**
 * The label cells of a print view, in document order. Names and codes are read from elements that hold text only.
 *
 * @return list<array{product: ?string, name: string, code: string, digits: ?string, svg: string, symbology: ?string, value: ?string}>
 */
function labelCells(string $html): array
{
    $chunks = preg_split('/(?=<[a-z][a-z0-9]*\b[^>]*\bdata-test="label-cell")/i', $html) ?: [];
    array_shift($chunks);
    $text = function (string $chunk, string $class): ?string {
        $found = preg_match('/<[a-z][a-z0-9]*\b[^>]*\bclass="[^"]*\b'.$class.'\b[^"]*"[^>]*>([^<]*)</i', $chunk, $m);

        return $found === 1 ? trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')) : null;
    };
    $cells = [];
    foreach ($chunks as $chunk) {
        preg_match('/^<[^>]*>/', $chunk, $cellTag);
        preg_match('/<svg\b[^>]*>.*?<\/svg>/is', $chunk, $svg);
        preg_match('/<svg\b[^>]*>/i', $svg[0] ?? '', $svgTag);
        $cells[] = [
            'product' => labelAttr($cellTag[0] ?? '', 'data-product'),
            'name' => $text($chunk, 'label-name') ?? '',
            'code' => $text($chunk, 'label-code') ?? '',
            'digits' => $text($chunk, 'label-digits'),
            'svg' => $svg[0] ?? '',
            'symbology' => labelAttr($svgTag[0] ?? '', 'data-symbology'),
            'value' => labelAttr($svgTag[0] ?? '', 'data-value'),
        ];
    }

    return $cells;
}

/**
 * What the printer will lay down, read from the SVG itself: the width and height in mm, the viewBox in modules and the
 * extent of the bars (`x` of the first bar, the end of the last one, in the same module units).
 *
 * @return array{width_mm: ?float, height_mm: ?float, view_w: float, view_h: float, min_x: float, max_x: float, bars: int, bar_heights: list<float>}
 */
function labelGeometry(string $svg): array
{
    preg_match('/<svg\b[^>]*>/i', $svg, $open);
    $tag = $open[0] ?? '';
    $mm = fn (?string $value) => $value !== null && preg_match('/^([\d.]+)\s*mm$/', trim($value), $m) === 1 ? (float) $m[1] : null;
    preg_match('/^\s*0\s+0\s+([\d.]+)\s+([\d.]+)\s*$/', (string) labelAttr($tag, 'viewBox'), $box);
    preg_match_all('/<rect\b[^>]*>/i', $svg, $rects);
    $starts = [];
    $ends = [];
    $heights = [];
    foreach ($rects[0] as $rect) {
        $x = (float) (labelAttr($rect, 'x') ?? 0);
        $starts[] = $x;
        $ends[] = $x + (float) (labelAttr($rect, 'width') ?? 0);
        $heights[] = (float) (labelAttr($rect, 'height') ?? 0);
    }

    return [
        'width_mm' => $mm(labelAttr($tag, 'width')),
        'height_mm' => $mm(labelAttr($tag, 'height')),
        'view_w' => (float) ($box[1] ?? 0),
        'view_h' => (float) ($box[2] ?? 0),
        'min_x' => $starts === [] ? 0.0 : min($starts),
        'max_x' => $ends === [] ? 0.0 : max($ends),
        'bars' => count($rects[0]),
        'bar_heights' => $heights,
    ];
}

// ─── A-LBL-02 Cetak label (S-55) opens prefilled ─────────────────────────────────────────────────────────────────────

test('A-LBL-02 opens Cetak label empty, and with the selected products at 1 label each in the order given', function () {
    $this->get('/labels')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('labels/create')
        ->where('lines', [])->where('source', null)->where('record', null)->where('skipped', [])
        ->where('limits', ['quantity' => 500, 'total' => 5000, 'cells' => 24]));

    $this->get("/labels?products={$this->toner->id},{$this->pen->id},{$this->map->id}")->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('labels/create')
            ->where('source', 'products')->where('record', null)->where('skipped', [])->has('lines', 3)
            ->where('lines.0.no', 1)->where('lines.0.quantity', 1)->where('lines.0.product.id', $this->toner->id)
            ->where('lines.0.product.code', 'P000103')->where('lines.0.product.name', 'Toner Printer Laser A4')
            ->where('lines.0.product.symbology', 'ean13')->where('lines.0.product.barcode', '0012345678905')
            ->where('lines.1.no', 2)->where('lines.1.quantity', 1)->where('lines.1.product.id', $this->pen->id)
            ->where('lines.1.product.symbology', 'code128')->where('lines.1.product.barcode', 'P000102')
            ->where('lines.2.no', 3)->where('lines.2.product.id', $this->map->id)
            ->where('lines.2.product.symbology', 'ean13')->where('lines.2.product.barcode', '4006381333931'));

    // The other symbologies of BR-108: a valid UPC-A, and barcodes that are not an EAN/UPC fall back to the product code.
    $this->get("/labels?products={$this->ink->id},{$this->folio->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('lines.0.product.symbology', 'upca')->where('lines.0.product.barcode', '036000291452')
        ->where('lines.1.product.symbology', 'code128')->where('lines.1.product.barcode', 'P000105'));
})->group('T-LBL-01');

test('A-LBL-02 leaves an inactive product out and names it, and ignores unknown, repeated and malformed ids', function () {
    $old = labelProduct('P000107', 'Barang Lama', [], active: false);

    $this->get("/labels?products={$this->pen->id},{$old->id},{$this->pen->id},999999,abc,,0")->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('source', 'products')->has('lines', 1)
            ->where('lines.0.product.id', $this->pen->id)->where('skipped', ['Barang Lama']));
    $this->get('/labels?products=abc')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('lines', []));
})->group('T-LBL-01');

test('A-LBL-02 prefills from a posted receipt: quantities round up to whole labels and stop at 500, lines that did not enter stock are left out', function () {
    $quarter = labelProduct('P000108', 'Lem Kertas');
    $tiny = labelProduct('P000109', 'Klip Kecil');
    $big = labelProduct('P000110', 'Staples Besar');
    $direct = labelProduct('P000111', 'Barang Langsung Klien');
    $retired = labelProduct('P000112', 'Barang Dinonaktifkan');

    // One standalone receipt: 2,5 → 3 labels, 24 → 24, 0,001 → 1, 1.200 → 500 (the largest quantity of one product).
    labelReceive([
        ['product_id' => $quarter->id, 'quantity' => '2.5'],
        ['product_id' => $this->pen->id, 'quantity' => '24'],
        ['product_id' => $tiny->id, 'quantity' => '0.001'],
        ['product_id' => $big->id, 'quantity' => '1200'],
        ['product_id' => $retired->id, 'quantity' => '2'],
    ])->assertSessionHasNoErrors();
    $retired->update(['is_active' => false]);
    $record = StockRecord::query()->where('type', 'receipt')->sole();

    $this->get("/labels?receipt={$record->id}")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('labels/create')->where('source', 'receipt')->where('record.id', $record->id)->where('record.number', 'TB-C001-2026-0001')
        ->has('lines', 4)
        ->where('lines.0.no', 1)->where('lines.0.product.id', $quarter->id)->where('lines.0.quantity', 3)
        ->where('lines.1.no', 2)->where('lines.1.product.id', $this->pen->id)->where('lines.1.quantity', 24)
        ->where('lines.2.product.id', $tiny->id)->where('lines.2.quantity', 1)
        ->where('lines.3.product.id', $big->id)->where('lines.3.quantity', 500)
        ->where('skipped', ['Barang Dinonaktifkan']));

    // A purchase receipt: a line that goes straight to the client ("Langsung ke klien") put nothing on a shelf.
    $purchase = new Purchase(['company_id' => $this->company->id, 'supplier_id' => Supplier::factory()->create()->id, 'status' => 'ordered', 'tax_mode' => 'none', 'order_date' => '2026-06-09', 'po_title' => 'Purchase Order']);
    $purchase->forceFill(['client_uuid' => (string) Str::uuid()])->save();
    $lines = [];
    foreach ([[$this->toner, '5', true], [$direct, '7', false]] as $i => [$product, $quantity, $intoStock]) {
        $line = new PurchaseLine(['position' => $i + 1, 'product_id' => $product->id, 'name' => $product->name, 'quantity' => $quantity, 'unit' => 'pcs', 'unit_price' => 1_000, 'into_stock' => $intoStock]);
        $line->purchase_id = $purchase->id;
        $line->save();
        $lines[] = $line;
    }
    labelReceive(
        array_map(fn (PurchaseLine $l) => ['purchase_line_id' => $l->id, 'quantity' => (string) (int) $l->quantity], $lines),
        ['source' => 'purchase', 'purchase_id' => $purchase->id],
    )->assertSessionHasNoErrors();
    $fromPurchase = StockRecord::query()->where('purchase_id', $purchase->id)->sole();

    $this->get("/labels?receipt={$fromPurchase->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('source', 'receipt')->has('lines', 1)->where('lines.0.product.id', $this->toner->id)->where('lines.0.quantity', 5)
        ->where('lines.0.product.symbology', 'ean13')->where('skipped', []));
})->group('T-LBL-01');

test('A-LBL-02 answers 404 for the receipt of another company, a cancelled receipt, a record that is not a receipt and an unknown one', function () {
    $other = Company::factory()->create(['code' => 'C002', 'legal_name' => 'PT Contoh C002']);
    labelReceive([['product_id' => $this->pen->id, 'quantity' => '4']])->assertSessionHasNoErrors();
    labelReceive([['product_id' => $this->toner->id, 'quantity' => '2']], ['company_id' => $other->id])->assertSessionHasNoErrors();
    $mine = StockRecord::query()->where('company_id', $this->company->id)->sole();
    $theirs = StockRecord::query()->where('company_id', $other->id)->sole();

    $admin = User::factory()->admin([$this->company])->create(['can_purchases' => false]);
    $this->actingAs($admin);
    $this->get("/labels?receipt={$mine->id}")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('lines.0.quantity', 4));
    $this->get("/labels?receipt={$theirs->id}")->assertNotFound();

    $this->actingAs($this->owner);
    $this->get("/labels?receipt={$theirs->id}")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('lines.0.quantity', 2));

    $this->post("/stock/records/{$mine->id}/cancel", ['reason' => 'Salah input jumlah barang'])->assertSessionHasNoErrors();
    $this->get("/labels?receipt={$mine->id}")->assertNotFound();
    $this->get('/labels?receipt='.MatrixRecords::count($this->company)->id)->assertNotFound();
    $this->get('/labels?receipt=999999')->assertNotFound();
    $this->get('/labels?receipt=abc')->assertNotFound();
})->group('T-LBL-01');

test('Cetak label needs inventory.manage: 403 for the page and the print view, sign-in for a guest, and no purchases.manage is needed', function () {
    $admin = User::factory()->admin([$this->company])->create(['can_purchases' => false]);
    $this->actingAs($admin);
    $this->get('/labels')->assertOk();
    $this->get(labelPrintUrl([[$this->pen, 1]]))->assertOk();

    // Every admin has inventory.manage, so the refusal is proven by taking the ability away from the gate.
    Gate::define('inventory.manage', fn () => false);
    $this->get('/labels')->assertForbidden();
    $this->get('/labels?products='.$this->pen->id)->assertForbidden();
    $this->get(labelPrintUrl([[$this->pen, 1]]))->assertForbidden();
    $this->actingAs($this->owner);
    $this->get('/labels')->assertForbidden();
    $this->get(labelPrintUrl([[$this->pen, 1]]))->assertForbidden();

    $this->app['auth']->forgetGuards();
    $this->flushSession();
    foreach (['/labels', '/labels?products='.$this->pen->id, labelPrintUrl([[$this->pen, 1]]), '/device/test-label?layout=a4'] as $url) {
        $this->get($url)->assertRedirect('/login');
    }
})->group('T-LBL-01');

// ─── A-LBL-01 the print view: validation ─────────────────────────────────────────────────────────────────────────────

test('A-LBL-01 refuses items that are not a list of active products with 1–500 labels each, and more than 5.000 labels in all', function () {
    $old = labelProduct('P000107', 'Barang Lama', [], active: false);
    $pen = $this->pen->id;
    $refused = [
        'no items' => '',
        'not a list' => 'abc',
        'no quantity' => (string) $pen,
        'quantity 0' => "{$pen}:0",
        'quantity above 500' => "{$pen}:501",
        'a fraction' => "{$pen}:1.5",
        'negative' => "{$pen}:-1",
        'not a number' => "{$pen}:x",
        'an unknown product' => '999999:1',
        'the same product twice' => "{$pen}:1,{$pen}:2",
        'a product that is inactive' => "{$old->id}:1",
        'a list with an empty entry' => "{$pen}:1,,{$this->toner->id}:1",
    ];
    // 11 products × 500 labels = 5.500 > 5.000, 10 × 500 = 5.000 is allowed.
    $many = Product::factory()->count(11)->create(['track_stock' => true]);
    $before = labelRowCounts();
    foreach ($refused as $why => $items) {
        $response = $this->get(labelPrintUrl($items));
        expect($response->getStatusCode())->toBe(302, $why)
            ->and(labelErrors()->has('items'))->toBeTrue("{$why} must be an error on items");
    }
    // The message names the product that cannot be printed (IS-12).
    $this->get(labelPrintUrl("{$old->id}:1"));
    expect(labelErrors()->first('items'))->toContain('Barang Lama')->toContain('nonaktif');

    $items = fn ($products) => $products->map(fn (Product $p) => "{$p->id}:500")->implode(',');
    $this->get(labelPrintUrl($items($many)));
    expect(labelErrors()->has('items'))->toBeTrue('more than 5.000 labels');
    $this->get(labelPrintUrl($items($many->take(10))))->assertOk();
    expect(labelRowCounts())->toBe($before);
})->group('T-LBL-01');

test('A-LBL-01 takes layout a4, roll58 or roll80, and a start position 1–24 on A4 only', function () {
    $items = [[$this->pen, 2]];
    foreach (['', 'a5', 'A4', 'roll60', '58'] as $layout) {
        $response = $this->get(labelPrintUrl($items, $layout));
        expect($response->getStatusCode())->toBe(302, "layout '{$layout}'")
            ->and(labelErrors()->has('layout'))->toBeTrue("layout '{$layout}'");
    }
    foreach ([0, 25, -1, 100] as $start) {
        $this->get(labelPrintUrl($items, 'a4', $start));
        expect(labelErrors()->has('start'))->toBeTrue("start {$start}");
    }
    $this->get('/labels/print?'.http_build_query(['layout' => 'a4', 'start' => 'x', 'items' => "{$this->pen->id}:1"]));
    expect(labelErrors()->has('start'))->toBeTrue('start x');
    // A start position has no meaning on a roll.
    foreach (['roll58', 'roll80'] as $layout) {
        $this->get(labelPrintUrl($items, $layout, 1));
        expect(labelErrors()->has('start'))->toBeTrue("start on {$layout}");
    }

    foreach ([null, 1, 24] as $start) {
        $this->get(labelPrintUrl($items, 'a4', $start))->assertOk();
    }
    foreach (['roll58', 'roll80'] as $layout) {
        $this->get(labelPrintUrl($items, $layout))->assertOk();
    }
})->group('T-LBL-01');

test('A-LBL-01 refuses a code too long to print at the minimum module width instead of shrinking the barcode', function () {
    $long = labelProduct(str_repeat('K', 40), 'Kode Sangat Panjang');
    foreach (['a4', 'roll58', 'roll80'] as $layout) {
        $this->get(labelPrintUrl([[$long, 1]], $layout));
        expect(labelErrors()->has('items'))->toBeTrue("layout {$layout} refuses the long code")
            ->and(labelErrors()->first('items'))->toContain('Kode Sangat Panjang');
    }
    // A normal code fits every layout.
    foreach (['a4', 'roll58', 'roll80'] as $layout) {
        $this->get(labelPrintUrl([[$this->pen, 1]], $layout))->assertOk();
    }
})->group('T-LBL-01');

test('A-LBL-01 answers the hidden print frame with a page that says why, not with a redirect back to Cetak label', function () {
    $old = labelProduct('P000107', 'Barang Lama', [], active: false);

    // The frame of P-PRINT would follow the redirect and print Cetak label itself, so it gets the reasons as a 422 page.
    $this->withHeaders(['Sec-Fetch-Dest' => 'iframe'])->get(labelPrintUrl("{$old->id}:1"))
        ->assertStatus(422)->assertSee('data-print-error', false)->assertSee('Barang Lama nonaktif.');
    // The browser's own navigation keeps the usual redirect with its errors.
    $this->flushHeaders();
    $this->get(labelPrintUrl("{$old->id}:1"))->assertRedirect();
    expect(labelErrors()->first('items'))->toContain('Barang Lama');
})->group('T-LBL-01');

// ─── A-LBL-01 the print view: content ────────────────────────────────────────────────────────────────────────────────

test('A-LBL-01 prints each product with its name, its code as text and an inline crispEdges SVG: EAN-13 or UPC-A of a valid manufacturer barcode, else Code 128 of the code', function () {
    $response = $this->get(labelPrintUrl([[$this->pen, 2], [$this->toner, 1], [$this->ink, 1], [$this->folio, 1], [$this->map, 1]]))->assertOk();
    $html = $response->getContent();
    expect($response->headers->get('Content-Type'))->toContain('text/html');

    $cells = labelCells($html);
    $expected = [
        [$this->pen, 'code128', 'P000102', null],
        [$this->pen, 'code128', 'P000102', null],
        [$this->toner, 'ean13', '0012345678905', '0012345678905'],
        [$this->ink, 'upca', '036000291452', '036000291452'],
        [$this->folio, 'code128', 'P000105', null],
        [$this->map, 'ean13', '4006381333931', '4006381333931'],
    ];
    expect($cells)->toHaveCount(count($expected));
    foreach ($expected as $i => [$product, $symbology, $value, $digits]) {
        $cell = $cells[$i];
        expect($cell['product'])->toBe((string) $product->id, "cell {$i}")
            ->and($cell['name'])->toBe($product->name, "cell {$i} name")
            ->and($cell['code'])->toBe($product->code, "cell {$i} code as text")
            ->and($cell['symbology'])->toBe($symbology, "cell {$i} symbology")
            ->and($cell['value'])->toBe($value, "cell {$i} encoded value")
            ->and($cell['digits'])->toBe($digits, "cell {$i} human-readable digits");
        // An inline SVG with shape-rendering: crispEdges; never an image or an external resource.
        expect($cell['svg'])->not->toBe('', "cell {$i} has an inline svg")
            ->and(preg_match('/shape-rendering\s*[=:]\s*["\']?crispEdges/i', $cell['svg']))->toBe(1, "cell {$i} crispEdges");
    }
    expect($html)->not->toContain('<img')->not->toContain('src="http')
        // The name is escaped, never printed as markup.
        ->toContain('Map &amp; Plastik &lt;A4&gt;')->not->toContain('<A4>');
})->group('T-LBL-01');

test('A-LBL-01 draws every barcode at module width ≥ 0.33 mm, bar height ≥ 10 mm and a quiet zone of ≥ 10 modules, as a real EAN-13, UPC-A or Code 128 symbol', function () {
    $html = $this->get(labelPrintUrl([[$this->pen, 1], [$this->toner, 1], [$this->ink, 1], [$this->map, 1]]))->assertOk()->getContent();

    foreach (labelCells($html) as $i => $cell) {
        $g = labelGeometry($cell['svg']);
        expect($g['view_w'])->toBeGreaterThan(0, "cell {$i} has a viewBox in modules")
            ->and($g['width_mm'])->not->toBeNull("cell {$i} width in mm")
            ->and($g['height_mm'])->not->toBeNull("cell {$i} height in mm")
            ->and($g['bars'])->toBeGreaterThan(10, "cell {$i} bars");
        // 0,33 mm; the 0,001 mm of slack is the rounding of the printed width.
        expect($g['width_mm'] / $g['view_w'])->toBeGreaterThanOrEqual(0.329, "cell {$i} module width in mm")
            ->and($g['height_mm'])->toBeGreaterThanOrEqual(10, "cell {$i} bar height in mm")
            ->and($g['min_x'])->toBeGreaterThanOrEqual(10 - 0.001, "cell {$i} quiet zone before the first bar, in modules")
            ->and($g['view_w'] - $g['max_x'])->toBeGreaterThanOrEqual(10 - 0.001, "cell {$i} quiet zone after the last bar, in modules");
        // The bars span the whole height of the SVG.
        foreach ($g['bar_heights'] as $height) {
            expect($height)->toEqualWithDelta($g['view_h'], 0.001, "cell {$i} bar height");
        }
        $symbol = $g['max_x'] - $g['min_x'];
        if (in_array($cell['symbology'], ['ean13', 'upca'], true)) {
            // EAN-13 and UPC-A are 95 modules wide, whatever the digits.
            expect($symbol)->toEqualWithDelta(95, 0.001, "cell {$i} {$cell['symbology']} symbol width");
        } else {
            // Code 128: 11 modules per symbol and a 13-module stop pattern.
            $rest = fmod($symbol - 13, 11);
            expect(min($rest, 11 - $rest))->toEqualWithDelta(0, 0.001, "cell {$i} code128 symbol width");
        }
    }
})->group('T-LBL-01');

test('A-LBL-01 prints one cell per label in the order given; A4 sheets hold 24 and a start position skips cells of the first sheet', function () {
    // A4, from the first cell: 4 labels fill part of one sheet.
    $html = $this->get(labelPrintUrl([[$this->pen, 3], [$this->toner, 1]], 'a4'))->assertOk()->getContent();
    expect(substr_count($html, 'data-test="label-cell"'))->toBe(4)
        ->and(substr_count($html, 'data-test="label-skip"'))->toBe(0)
        ->and(substr_count($html, 'data-test="label-sheet"'))->toBe(1)
        ->and(array_column(labelCells($html), 'code'))->toBe(['P000102', 'P000102', 'P000102', 'P000103'])
        ->and($html)->toContain('data-layout="a4"')
        ->and(preg_match('/@page\s*\{[^}]*size:\s*A4/i', $html))->toBe(1);

    // A partly used sheet: start at cell 3 skips 2 cells, and they come before the first label.
    $html = $this->get(labelPrintUrl([[$this->pen, 4]], 'a4', 3))->assertOk()->getContent();
    expect(substr_count($html, 'data-test="label-cell"'))->toBe(4)
        ->and(substr_count($html, 'data-test="label-skip"'))->toBe(2)
        ->and(substr_count($html, 'data-test="label-sheet"'))->toBe(1)
        ->and(strrpos($html, 'data-test="label-skip"'))->toBeLessThan(strpos($html, 'data-test="label-cell"'));

    // 30 labels from cell 5: 4 skipped + 30 = 34 cells, so 2 sheets (20 labels, then 10).
    $html = $this->get(labelPrintUrl([[$this->pen, 30]], 'a4', 5))->assertOk()->getContent();
    expect(substr_count($html, 'data-test="label-cell"'))->toBe(30)
        ->and(substr_count($html, 'data-test="label-skip"'))->toBe(4)
        ->and(substr_count($html, 'data-test="label-sheet"'))->toBe(2);

    // The last cell of a sheet: 23 skipped, the first label closes the sheet and the next two open the second.
    $html = $this->get(labelPrintUrl([[$this->pen, 3]], 'a4', 24))->assertOk()->getContent();
    expect(substr_count($html, 'data-test="label-skip"'))->toBe(23)
        ->and(substr_count($html, 'data-test="label-sheet"'))->toBe(2);

    // A roll prints one label per row: no sheet and no skipped cell, and the page is as wide as the roll.
    foreach (['roll58' => '58mm', 'roll80' => '80mm'] as $layout => $width) {
        $html = $this->get(labelPrintUrl([[$this->pen, 2], [$this->ink, 3]], $layout))->assertOk()->getContent();
        expect(substr_count($html, 'data-test="label-cell"'))->toBe(5)
            ->and(substr_count($html, 'data-test="label-skip"'))->toBe(0)
            ->and(substr_count($html, 'data-test="label-sheet"'))->toBe(0)
            ->and($html)->toContain("data-layout=\"{$layout}\"")
            ->and(preg_match('/@page\s*\{[^}]*size:\s*'.$width.'/i', $html))->toBe(1, "{$layout} page width")
            ->and(array_column(labelCells($html), 'code'))->toBe(['P000102', 'P000102', 'P000104', 'P000104', 'P000104']);
    }
})->group('T-LBL-01');

test('A-LBL-01 prints a full 500-label run of one product', function () {
    $html = $this->get(labelPrintUrl([[$this->pen, 500]], 'a4'))->assertOk()->getContent();
    expect(substr_count($html, 'data-test="label-cell"'))->toBe(500)
        ->and(substr_count($html, 'data-test="label-sheet"'))->toBe(21);
})->group('T-LBL-01');

// ─── A-DEV-03 Cetak label uji ────────────────────────────────────────────────────────────────────────────────────────

test('A-DEV-03 prints three sample labels (EAN-13 with a leading zero, UPC-A, Code 128 alphanumeric) in each layout for any signed-in user', function () {
    $admin = User::factory()->admin([$this->company])->create(['can_purchases' => false]);
    foreach ([$this->owner, $admin] as $user) {
        $this->actingAs($user);
        foreach (['a4', 'roll58', 'roll80'] as $layout) {
            $html = $this->get("/device/test-label?layout={$layout}")->assertOk()->getContent();
            $cells = labelCells($html);
            expect($cells)->toHaveCount(3)
                ->and(array_column($cells, 'symbology'))->toBe(['ean13', 'upca', 'code128'])
                ->and(array_column($cells, 'value'))->toBe(['0012345678905', '036000291452', 'Uji128-ABC'])
                ->and(array_column($cells, 'code'))->toBe(['0012345678905', '036000291452', 'Uji128-ABC'])
                ->and($cells[0]['name'])->not->toBe('')
                ->and($html)->toContain("data-layout=\"{$layout}\"");
            foreach ($cells as $i => $cell) {
                $g = labelGeometry($cell['svg']);
                expect(preg_match('/shape-rendering\s*[=:]\s*["\']?crispEdges/i', $cell['svg']))->toBe(1, "sample {$i} crispEdges")
                    ->and($g['width_mm'] / $g['view_w'])->toBeGreaterThanOrEqual(0.329)
                    ->and($g['height_mm'])->toBeGreaterThanOrEqual(10)
                    ->and($g['min_x'])->toBeGreaterThanOrEqual(10 - 0.001)
                    ->and($g['view_w'] - $g['max_x'])->toBeGreaterThanOrEqual(10 - 0.001);
            }
        }
    }

    foreach (['', 'a5', 'roll60'] as $layout) {
        $this->get('/device/test-label?layout='.$layout);
        expect(labelErrors()->has('layout'))->toBeTrue("layout '{$layout}'");
    }
})->group('T-LBL-01');

// ─── printing stores nothing ─────────────────────────────────────────────────────────────────────────────────────────

test('opening Cetak label, printing it and printing the sample labels store nothing: no row anywhere, and the record count stays', function () {
    labelReceive([['product_id' => $this->pen->id, 'quantity' => '3', 'unit_cost' => 4_000]])->assertSessionHasNoErrors();
    $record = StockRecord::query()->sole();
    $before = labelRowCounts();
    $balances = DB::table('stock_balances')->get()->all();

    foreach ([
        '/labels', "/labels?products={$this->pen->id},{$this->toner->id}", "/labels?receipt={$record->id}",
        labelPrintUrl([[$this->pen, 24], [$this->toner, 2]]), labelPrintUrl([[$this->pen, 24]], 'a4', 7),
        labelPrintUrl([[$this->ink, 2]], 'roll58'), labelPrintUrl([[$this->ink, 2]], 'roll80'),
        '/device/test-label?layout=a4', '/device/test-label?layout=roll58',
    ] as $url) {
        $this->get($url)->assertOk();
    }

    expect(labelRowCounts())->toBe($before)
        ->and(DB::table('stock_balances')->get()->all())->toEqual($balances)
        ->and(StockRecord::query()->count())->toBe(1);
})->group('T-LBL-01');
