<?php

use App\Domain\Documents\DocumentRenderer;
use App\Models\Client;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Project;
use App\Models\ProjectItem;
use App\Models\StockRecord;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Smalot\PdfParser\Parser;
use Tests\Support\BillingActions;
use Tests\Support\DeliveryScenario;
use Tests\Support\DocumentFixtures;

/*
| T-SEC-06: the server recomputes every total, status, cost and number, and ignores or refuses what the client adds
| (CS-06); text with HTML, script or template syntax is shown as text in the UI and in the PDFs; a remote image URL or a
| file:// path in a field makes dompdf neither connect nor read; every query binds its values.
*/

/** The hostile strings every text field may hold: markup, script, Blade and JavaScript template syntax, a remote and a local image. */
const HOSTILE_TEXT = '<script>alert(1)</script> <b>tebal</b> {{ 7*7 }} @php echo 1; @endphp ${7*7} {!! "x" !!}';

// ─── The client never sets a total, a status, a number or a cost ──────────────────────────────────────────────────────

test('an invoice takes its figures, status and ownership from the project, whatever the client sends', function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make();
    BillingActions::prepare($this->s, 'exclusive');
    $this->actingAs($this->s->owner);
    $other = Company::factory()->create(['code' => 'C009']);
    $reference = BillingActions::draft(['kind' => 'termin', 'termin_percent' => '10']);

    $hostile = BillingActions::draft([
        'kind' => 'termin', 'termin_percent' => '10', 'subtotal' => 1, 'ppn' => 1, 'total' => 1, 'dpp' => 1, 'status' => 'final',
        'number' => 'HACK/0001', 'billed_date' => '2026-06-01', 'due_date' => '2020-01-01', 'payment_status' => 'paid', 'paid' => 22_400_000,
        'company_id' => $other->id, 'project_id' => 999_999, 'created_by' => 999_999, 'version' => 99, 'termin_no' => 7,
    ]);

    expect([$hostile->subtotal, $hostile->ppn, $hostile->total])->toBe([$reference->subtotal, $reference->ppn, $reference->total])
        ->and($hostile->total)->toBeGreaterThan(1)
        ->and($hostile->status)->toBe('draft')->and($hostile->billed_date)->toBeNull()->and($hostile->due_date)->toBeNull()
        ->and($hostile->company_id)->toBe($this->s->company->id)->and($hostile->project_id)->toBe($this->s->project->id)
        ->and($hostile->termin_no)->toBe(2)->and($hostile->created_by)->toBe($this->s->owner->id)
        ->and(Invoice::query()->where('company_id', $other->id)->exists())->toBeFalse();
    // No client-sent number reaches the document either.
    expect(DB::table('documents')->where('number', 'like', '%HACK%')->exists())->toBeFalse();
})->group('T-SEC-06');

test('a payment takes its status, ownership and effect on the invoice from the server', function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make();
    BillingActions::prepare($this->s, 'exclusive');
    $this->actingAs($this->s->owner);
    $invoice = BillingActions::final();
    BillingActions::mark($invoice, ['billed_date' => '2026-06-10'])->assertSessionHasNoErrors();
    $other = Company::factory()->create(['code' => 'C009']);

    BillingActions::pay($invoice->fresh(), [
        'cash_amount' => 1_000_000, 'status' => 'void', 'void_reason' => 'Dibatalkan', 'payment_status' => 'paid', 'remaining' => 0,
        'settled' => 22_400_000, 'company_id' => $other->id, 'project_id' => 999_999, 'invoice_id' => 999_999, 'created_by' => 999_999,
    ])->assertSessionHasNoErrors();

    $payment = Payment::query()->sole();
    $balance = DB::table('invoice_balances')->where('invoice_id', $invoice->id)->first();
    expect($payment->status)->toBe('active')->and($payment->invoice_id)->toBe($invoice->id)->and($payment->company_id)->toBe($this->s->company->id)
        ->and($payment->project_id)->toBe($this->s->project->id)->and($payment->created_by)->toBe($this->s->owner->id)
        ->and($balance->payment_status)->toBe('partial')->and((int) $balance->remaining)->toBe($invoice->total - 1_000_000);
})->group('T-SEC-06');

test('saving items recomputes every line amount and the project total, and a project takes its number, status and company from the server', function () {
    $company = Company::factory()->create(['code' => 'C001']);
    $outside = Company::factory()->create(['code' => 'C002']);
    $admin = User::factory()->admin([$company->id])->create();
    $client = Client::factory()->create();
    $this->actingAs($admin);

    // The prefix uses the current business year in Jakarta. Freeze the application clock used by RecordNumber.
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    // A project: number, status and version are the server's; a company out of scope is refused.
    $this->post('/projects', [
        'company_id' => $company->id, 'client_id' => $client->id, 'title' => 'Proyek Contoh', 'channel' => 'reguler', 'client_uuid' => (string) Str::uuid(),
        'number' => 'HACK-001', 'status' => 'completed', 'version' => 50, 'tax_mode' => 'exclusive', 'created_by' => 999_999, 'total' => 1,
    ])->assertSessionHasNoErrors();
    $project = Project::query()->sole();
    expect($project->number)->toBe('C001-2026-001')->and($project->status->value)->toBe('quotation')->and($project->version)->toBe(1)
        ->and($project->tax_mode->value)->toBe('none')->and($project->created_by)->toBe($admin->id);
    $this->post('/projects', ['company_id' => $outside->id, 'client_id' => $client->id, 'title' => 'Lain', 'channel' => 'reguler', 'client_uuid' => (string) Str::uuid()])
        ->assertSessionHasErrors('company_id');
    expect(Project::query()->where('company_id', $outside->id)->exists())->toBeFalse();

    // Items: amounts, totals and tax are computed; sent figures and a company id on the row are ignored.
    $this->put("/projects/{$project->id}/items", [
        'version' => 1, 'tax_mode' => 'none', 'subtotal' => 1, 'total' => 1, 'ppn' => 1, 'dpp' => 1,
        'items' => [['id' => null, 'product_id' => null, 'kind' => 'goods', 'name' => 'Kertas A4', 'quantity' => '10', 'unit' => 'rim', 'unit_price' => 58_000,
            'amount' => 1, 'total' => 1, 'line_total' => 1, 'company_id' => $outside->id, 'project_id' => 999_999]],
    ])->assertSessionHasNoErrors();
    $item = ProjectItem::query()->sole();
    expect($item->amount)->toBe(580_000)->and($item->company_id)->toBe($company->id)->and($item->project_id)->toBe($project->id);
})->group('T-SEC-06');

test('a stock record takes its number, status, posting and value from the server', function () {
    $company = Company::factory()->create(['code' => 'C001']);
    $outside = Company::factory()->create(['code' => 'C002']);
    $owner = User::factory()->owner()->create();
    $admin = User::factory()->admin([$company->id])->create();
    $product = Product::factory()->create(['name' => 'Map Folio', 'unit' => 'pcs', 'track_stock' => true]);
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->actingAs($owner);

    $this->post('/stock/receipts', [
        'company_id' => $company->id, 'source' => 'opening', 'record_date' => '2026-06-09', 'client_uuid' => (string) Str::uuid(),
        'number' => 'HACK-TB', 'status' => 'draft', 'posted_at' => '2020-01-01 00:00:00', 'posted_by' => 999_999, 'sequence' => 500, 'version' => 9,
        'lines' => [['product_id' => $product->id, 'quantity' => '4', 'unit_cost' => 2_500, 'value' => 1, 'amount' => 1, 'cost_incomplete' => true]],
    ])->assertSessionHasNoErrors();

    // PostgreSQL stamps a posted receipt to the transaction's second, independently of the application test clock.
    $postedAt = CarbonImmutable::parse(DB::scalar('select transaction_timestamp()::timestamptz(0)'));
    $record = StockRecord::query()->sole();
    $movement = DB::table('stock_movements')->sole();
    $balance = DB::table('stock_balances')->where('product_id', $product->id)->first();
    expect($record->number)->toBe('TB-C001-2026-0001')->and($record->status)->toBe('posted')->and($record->sequence)->toBe(1)
        ->and($record->posted_by)->toBe($owner->id)->and($record->posted_at->equalTo($postedAt))->toBeTrue()
        ->and((int) $movement->value)->toBe(10_000)->and((int) $balance->value)->toBe(10_000)->and((bool) $balance->cost_incomplete)->toBeFalse();

    // A company out of the admin's scope is refused, with nothing written.
    $this->actingAs($admin);
    $this->post('/stock/receipts', [
        'company_id' => $outside->id, 'source' => 'opening', 'record_date' => '2026-06-09', 'client_uuid' => (string) Str::uuid(),
        'lines' => [['product_id' => $product->id, 'quantity' => '1', 'unit_cost' => 1_000]],
    ])->assertSessionHasErrors('company_id');
    expect(StockRecord::query()->count())->toBe(1);
})->group('T-SEC-06');

// ─── Text is text: in the UI props, the print view and the PDFs ───────────────────────────────────────────────────────

test('hostile text is stored as typed and printed as text in the Blade print view', function () {
    $company = Company::factory()->create(['code' => 'C001', 'legal_name' => 'CV <b>Contoh</b>']);
    $owner = User::factory()->owner()->create();
    $product = Product::factory()->create(['name' => HOSTILE_TEXT, 'unit' => 'pcs', 'track_stock' => true]);
    $this->actingAs($owner);
    $this->post('/stock/receipts', [
        'company_id' => $company->id, 'source' => 'opening', 'record_date' => '2026-06-09', 'client_uuid' => (string) Str::uuid(),
        'supplier_reference' => '<img src=x onerror=alert(1)>', 'lines' => [['product_id' => $product->id, 'quantity' => '1', 'unit_cost' => 1_000]],
    ])->assertSessionHasNoErrors();
    $record = StockRecord::query()->sole();

    $print = $this->get("/stock/records/{$record->id}/print")->assertOk();
    $print->assertDontSee('<script>alert(1)</script>', false)->assertDontSee('<img src=x', false)->assertDontSee('<b>tebal</b>', false);
    $print->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)->assertSee('{{ 7*7 }}', false)->assertSee('@php', false);
    expect($print->getContent())->not->toContain('49 ');

    // The page data keeps the exact text (React escapes it on screen); the Inertia payload itself is HTML-safe JSON.
    $page = $this->get("/stock/records/{$record->id}");
    $page->assertOk();
    expect($page->getContent())->not->toContain('<script>alert(1)</script>');
})->group('T-SEC-06');

/** Extracted PDF text with spaces collapsed. */
function sec6PdfText(string $bytes): string
{
    return preg_replace('/[\x{00A0}\s]+/u', ' ', (new Parser)->parseContent($bytes)->getText());
}

test('hostile text in a document is printed as text, never as markup, a template or a script', function () {
    $snapshot = DocumentFixtures::pnw([
        'party' => ['name' => HOSTILE_TEXT, 'unit' => '<iframe src="http://127.0.0.1:9/"></iframe>', 'address' => '<style>body{display:none}</style>', 'city' => 'Yogyakarta'],
        'project' => ['title' => 'Judul {{ 7*7 }} <b>tebal</b>'],
        'options' => ['notes' => '@include(\'x\') {{ config(\'app.key\') }}', 'terms' => "<u>syarat</u>\n@php echo 1; @endphp"],
    ], 2);
    $snapshot['lines'][0]['name'] = HOSTILE_TEXT;

    $text = sec6PdfText(app(DocumentRenderer::class)->render($snapshot, false, [])->bytes);

    expect($text)->toContain('<script>alert(1)</script>')->toContain('<b>tebal</b>')->toContain('{{ 7*7 }}')->toContain('@php echo 1; @endphp')
        ->toContain('${7*7}')->toContain('<iframe src="http://127.0.0.1:9/">')->toContain('<style>body{display:none}</style>')
        ->toContain('<u>syarat</u>')->not->toContain('base64:');
    // The text of the template syntax was never evaluated.
    expect($text)->not->toContain('Judul 49');
})->group('T-SEC-06', 'T-DOC-06');

/** A listener on a free local port: the PDF engine must never connect to it. */
function sec6Listener(): array
{
    $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    expect($server)->not->toBeFalse();
    $port = (int) substr(strrchr((string) stream_socket_get_name($server, false), ':'), 1);
    stream_set_blocking($server, false);

    return [$server, $port];
}

test('a remote image URL, a protocol-relative one and a file:// path cause no network or file access in dompdf', function () {
    [$server, $port] = sec6Listener();
    $secret = tempnam(sys_get_temp_dir(), 'sec6').'.png';
    // A real, tiny PNG outside the chroot: if the engine read it, the PDF would embed an image.
    file_put_contents($secret, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
    $pdfs = [];
    foreach ([
        'remote' => "http://127.0.0.1:{$port}/logo.png",
        'relative' => "//127.0.0.1:{$port}/logo.png",
        'local file' => 'file://'.$secret,
        'plain path' => $secret,
        'traversal' => resource_path('views/documents/../../../'.basename($secret)),
    ] as $label => $source) {
        $pdfs[$label] = app(DocumentRenderer::class)->render(DocumentFixtures::pnw([], 1), false, ['logo' => $source])->bytes;
    }

    // No connection was made to the listener, and none of the files was embedded.
    expect(@stream_socket_accept($server, 0.4))->toBeFalse();
    foreach ($pdfs as $label => $bytes) {
        expect($bytes)->toStartWith('%PDF')->and(str_contains($bytes, '/Subtype /Image'))->toBeFalse("{$label} embedded an image");
    }

    // The control: the same logo as a data URI is embedded, so the check above can fail.
    $dataUri = 'data:image/png;base64,'.base64_encode((string) file_get_contents($secret));
    $control = app(DocumentRenderer::class)->render(DocumentFixtures::pnw([], 1), false, ['logo' => $dataUri])->bytes;
    expect(str_contains($control, '/Subtype /Image'))->toBeTrue();
    fclose($server);
    @unlink($secret);
})->group('T-SEC-06', 'T-DOC-06');

// ─── Queries bind their values ─────────────────────────────────────────────────────────────────────────────────────────

test('hostile search text is a value: it matches nothing, drops nothing and never acts as a wildcard', function () {
    $company = Company::factory()->create(['code' => 'C001']);
    $owner = User::factory()->owner()->create();
    Client::factory()->create(['name' => 'Klien Contoh']);
    Product::factory()->create(['name' => 'Kertas Contoh', 'code' => 'P000101']);
    Project::factory()->for($company)->create(['title' => 'Proyek Contoh']);
    $this->actingAs($owner);
    $before = [DB::table('clients')->count(), DB::table('products')->count(), DB::table('users')->count(), DB::table('projects')->count()];
    $attacks = ["' OR '1'='1", '"; DROP TABLE clients; --', "'; DELETE FROM products; --", '%', '_', '\\', '%%', "1' UNION SELECT password FROM users --", str_repeat('x', 5_000)];
    $endpoints = ['/projects?q=', '/clients?q=', '/suppliers?q=', '/products?q=', '/documents?q=', '/invoices?q=', '/purchases?q=', '/stock?q=', '/stock/records?q=', '/search?q=', '/products/lookup?code=', '/clients/search?q='];

    foreach ($endpoints as $endpoint) {
        foreach ($attacks as $attack) {
            $status = $this->getJson($endpoint.rawurlencode(substr($attack, 0, 200)))->getStatusCode();
            expect($status)->toBeIn([200, 404, 422], "{$endpoint} {$attack}");
        }
    }
    // A wildcard typed by the user is a literal character: it finds nothing where nothing contains it.
    foreach (['/clients?q=%25', '/products?q=%25', '/projects?q=_'] as $url) {
        $this->get($url)->assertInertia(fn ($page) => $page->where('filters.q', str_starts_with($url, '/projects') ? '_' : '%')->etc());
    }
    expect([DB::table('clients')->count(), DB::table('products')->count(), DB::table('users')->count(), DB::table('projects')->count()])->toBe($before);
    $listed = $this->get('/clients?q=%25')->inertiaProps('clients.meta.total');
    expect($listed)->toBe(0);
})->group('T-SEC-06');

test('raw SQL in the application binds its values: only reviewed fragments interpolate', function () {
    // Raw fragments whose interpolated part is a server-made constant (a table name from a fixed list, a decimal from
    // BigDecimal, the business date), reviewed once. Anything new must bind its value with `?`.
    $reviewed = [
        'app/Models/Company.php' => 1,                        // `{$table}` and `{$where}` from the fixed list of usage checks
        'app/Domain/Stock/StockLedger.php' => 1,              // `quantity + {decimal}` and `value + ({int})` from BigDecimal and int
        'app/Http/Controllers/InvoiceController.php' => 2,    // `date '{business date}'` from the server's own business date
        'app/Domain/Reports/SalesReport.php' => 1,            // `to_char({column}, 'YYYY-MM')` of a fixed column name (JOGJA-GAP-005)
    ];
    $pattern = '/(whereRaw|selectRaw|orderByRaw|havingRaw|groupByRaw|fromRaw|DB::raw|DB::select|DB::selectOne|DB::statement|DB::unprepared|DB::insert|DB::update|DB::delete)\(\s*(?:"[^"\n]*(?:\{\$|\$\w)[^"\n]*"|\'[^\'\n]*\'\s*\.\s*\$|"[^"\n]*"\s*\.\s*\$)/';
    $found = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('app')));
    foreach ($files as $file) {
        if (! $file->isFile() || $file->getExtension() !== 'php') {
            continue;
        }
        $relative = str_replace('\\', '/', substr($file->getPathname(), strlen(base_path()) + 1));
        $count = preg_match_all($pattern, (string) file_get_contents($file->getPathname()));
        if ($count > 0) {
            $found[$relative] = $count;
        }
    }
    ksort($found);
    ksort($reviewed);

    expect($found)->toBe($reviewed, 'A raw SQL fragment interpolates a variable: bind it with ? or review it here');
})->group('T-SEC-06');
