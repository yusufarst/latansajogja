<?php

use App\Models\Company;
use App\Models\User;
use App\Support\BusinessDate;
use App\Support\ProductPhotos;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Database\Seeders\ShowcaseCatalog;
use Database\Seeders\ShowcaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

/*
| T-DEMO-01: the preview's showcase data (docs/07 §12). The seeder plays about fifty projects through the application's own routes,
| so these tests prove the invariants of the result, not the seeder's own bookkeeping: every figure below is read back from the database.
*/

/** The number of rows of every table, to prove that a second run changes nothing. */
function showcaseRowCounts(): array
{
    $counts = [];
    foreach (DB::select("select tablename from pg_tables where schemaname = 'public' and tablename not in ('sessions', 'cache', 'cache_locks') order by 1") as $table) {
        $counts[$table->tablename] = (int) DB::table($table->tablename)->count();
    }

    return $counts;
}

/** @return int The number of rows a query returns (an invariant holds when this is 0). */
function showcaseViolations(string $sql): int
{
    return count(DB::select($sql));
}

test('T-DEMO-01 the showcase builds the whole demo and keeps its invariants, and a second run changes nothing', function () {
    Storage::fake('local');
    putenv('DEMO_PASSWORD=kata-sandi-demo-uji');
    $this->seed(DemoSeeder::class);
    $this->seed(ShowcaseSeeder::class);
    putenv('DEMO_PASSWORD');

    // Companies, people and master data -------------------------------------------------------------------------------------------
    expect(Company::query()->orderBy('code')->pluck('code')->all())->toBe(['C001', 'C002', 'C003', 'C004']);
    $today = BusinessDate::today();
    expect(Company::query()->where('code', 'C003')->sole()->taxOn($today)->isPkp)->toBeFalse()
        ->and(Company::query()->where('code', 'C004')->sole()->taxOn($today)->isPkp)->toBeTrue();
    foreach (Company::query()->whereIn('code', ['C003', 'C004'])->get() as $company) {
        expect($company->npwp)->not->toBeNull()
            ->and($company->address)->not->toBeNull()
            ->and(DB::table('company_signatories')->where('company_id', $company->id)->exists())->toBeTrue()
            ->and(DB::table('company_bank_accounts')->where('company_id', $company->id)->where('is_default', true)->exists())->toBeTrue();
    }
    $admin1 = User::query()->where('email', 'admin1@example.test')->sole();
    expect($admin1->companies()->count())->toBe(3)
        ->and(User::query()->where('role', 'admin')->count())->toBeGreaterThanOrEqual(5)
        ->and(User::query()->where('is_active', false)->count())->toBeGreaterThanOrEqual(1)
        ->and(User::query()->where('email', 'not like', '%@example.test')->count())->toBe(0)
        ->and(Hash::check('kata-sandi-demo-uji', User::query()->where('email', 'admin.gudang@example.test')->value('password')))->toBeTrue();
    expect(DB::table('clients')->count())->toBeGreaterThanOrEqual(20)
        ->and(DB::table('client_contacts')->count())->toBeGreaterThanOrEqual(30)
        ->and(DB::table('client_units')->count())->toBeGreaterThanOrEqual(10)
        ->and(DB::table('suppliers')->count())->toBeGreaterThanOrEqual(8);
    foreach (['instansi', 'sekolah', 'perusahaan'] as $kind) {
        expect(DB::table('clients')->where('kind', $kind)->exists())->toBeTrue();
    }

    $names = array_column(ShowcaseCatalog::products(), 'name');
    $showcase = DB::table('products')->whereIn('name', $names);
    expect((clone $showcase)->count())->toBe(count($names))->toBeGreaterThanOrEqual(60)
        ->and((clone $showcase)->where('is_active', false)->count())->toBeGreaterThanOrEqual(1)
        ->and((clone $showcase)->whereNotNull('photo_sha256')->count())->toBeGreaterThanOrEqual(30)
        ->and((clone $showcase)->where('kind', 'service')->count())->toBeGreaterThanOrEqual(5);
    foreach (DB::table('product_barcodes')->where('barcode', 'like', '2%')->pluck('barcode') as $barcode) {
        $sum = 0;
        foreach (str_split(substr($barcode, 0, 12)) as $i => $digit) {
            $sum += (int) $digit * ($i % 2 === 0 ? 1 : 3);
        }
        expect(strlen($barcode))->toBe(13)
            ->and((int) $barcode[12])->toBe((10 - $sum % 10) % 10);
    }
    expect(DB::table('product_barcodes')->where('barcode', 'like', '2%')->count())->toBeGreaterThanOrEqual(20);

    // Photos: the application's own pipeline wrote the full size and the thumbnail of every picture on the disk --------------------
    $disk = Storage::disk('local');
    foreach (DB::table('products')->whereNotNull('photo_sha256')->pluck('photo_sha256') as $sha) {
        expect($disk->exists(ProductPhotos::path($sha, 'full')))->toBeTrue()
            ->and($disk->exists(ProductPhotos::path($sha, 'thumb')))->toBeTrue();
    }

    // Projects: every status, every company, spread over the last year -------------------------------------------------------------
    expect(DB::table('projects')->count())->toBeGreaterThanOrEqual(40);
    foreach (['quotation', 'active', 'completed', 'completed_with_note', 'cancelled'] as $status) {
        $this->assertTrue(DB::table('projects')->where('status', $status)->exists(), "no project is {$status}");
    }
    foreach (Company::query()->pluck('id') as $id) {
        expect(DB::table('projects')->where('company_id', $id)->exists())->toBeTrue();
    }
    $oldest = DB::table('projects')->min('created_at');
    $newest = DB::table('projects')->max('created_at');
    expect(CarbonImmutable::parse($oldest)->diffInDays(now(), true))->toBeGreaterThan(330)
        ->and(CarbonImmutable::parse($newest)->diffInDays(now(), true))->toBeLessThan(10);
    foreach (['PNW', 'PO', 'SJ', 'BAST', 'BAPB', 'INV', 'KW', 'SPP'] as $type) {
        $this->assertTrue(DB::table('documents')->where('type', $type)->where('status', 'final')->exists(), "no final {$type}");
    }
    expect(DB::table('documents')->where('status', 'void')->exists())->toBeTrue()
        ->and(DB::table('documents')->where('status', 'revised')->exists())->toBeTrue()
        ->and(DB::table('deliveries')->where('status', 'received')->exists())->toBeTrue()
        ->and(DB::table('delivery_returns')->exists())->toBeTrue()
        ->and(DB::table('payments')->where('status', 'void')->exists())->toBeTrue()
        ->and(DB::table('payment_deductions')->exists())->toBeTrue()
        ->and(DB::table('purchases')->where('status', 'partially_received')->exists())->toBeTrue()
        ->and(DB::table('purchases')->where('status', 'received')->exists())->toBeTrue();

    // Document numbers: unique, and the sequence has no gap (a KW and its LKW share one number by design) -------------------------
    expect(showcaseViolations("select number from documents where status = 'final' and type <> 'LKW' group by number having count(*) > 1"))->toBe(0)
        ->and(showcaseViolations("select 1 from documents where sequence is not null and (number is null or status = 'draft')"))->toBe(0);
    $sequences = DB::table('documents')->whereNotNull('sequence')->selectRaw('count(distinct sequence) as n, min(sequence) as low, max(sequence) as high')->first();
    expect((int) $sequences->n)->toBe((int) $sequences->high - (int) $sequences->low + 1)->toBeGreaterThan(150)
        ->and((int) DB::table('document_issues')->where('event', 'issued')->distinct()->count('sequence'))->toBe((int) $sequences->n);

    // Invoices, payments and receivables reconcile ----------------------------------------------------------------------------------
    expect(showcaseViolations('select 1 from invoice_balances where cash_in + deductions + write_off > total or remaining < 0 or remaining <> total - cash_in - deductions - write_off'))->toBe(0)
        ->and(showcaseViolations("select 1 from invoices i where i.status = 'final' and (i.subtotal <> coalesce((select sum(l.amount) from invoice_lines l where l.invoice_id = i.id), 0) or i.total <> i.subtotal + i.ppn)"))->toBe(0)
        ->and(showcaseViolations("select 1 from payments p where p.status = 'active' and p.cash_amount < 0"))->toBe(0);
    $status = DB::table('invoice_balances')->selectRaw('payment_status, count(*) as n')->groupBy('payment_status')->pluck('n', 'payment_status')->all();
    expect($status)->toHaveKeys(['paid', 'partial', 'unpaid'])->not->toHaveKey('overpaid');
    $ageing = DB::table('invoice_balances as b')->join('invoices as i', 'i.id', '=', 'b.invoice_id')->where('b.remaining', '>', 0)->whereNotNull('i.billed_date')
        ->selectRaw("count(*) filter (where i.due_date >= date '{$today}') as current,
            count(*) filter (where date '{$today}' - i.due_date between 1 and 30) as d30,
            count(*) filter (where date '{$today}' - i.due_date between 31 and 60) as d60,
            count(*) filter (where date '{$today}' - i.due_date between 61 and 90) as d90,
            count(*) filter (where date '{$today}' - i.due_date > 90) as d90plus")->first();
    foreach (['current', 'd30', 'd60', 'd90', 'd90plus'] as $bucket) {
        $this->assertGreaterThanOrEqual(1, (int) $ageing->{$bucket}, "ageing bucket {$bucket} is empty");
    }

    // Stock: the balance of every product is the sum of its movements, and nothing is negative ---------------------------------------
    expect(showcaseViolations('select 1 from stock_balances b left join (select company_id, product_id, sum(quantity) as q, sum(value) as v from stock_movements group by 1, 2) m
        on m.company_id = b.company_id and m.product_id = b.product_id where b.quantity <> coalesce(m.q, 0) or b.value <> coalesce(m.v, 0)'))->toBe(0)
        ->and(showcaseViolations('select 1 from stock_balances where quantity < 0 or value < 0'))->toBe(0)
        ->and(showcaseViolations('select 1 from stock_movements m left join stock_balances b on b.company_id = m.company_id and b.product_id = m.product_id where b.product_id is null'))->toBe(0);
    foreach (['receipt', 'delivery', 'issue', 'count', 'return', 'receipt_cancel', 'delivery_cancel'] as $kind) {
        $this->assertTrue(DB::table('stock_movements')->where('kind', $kind)->exists(), "no {$kind} movement");
    }
    $this->assertTrue(DB::table('stock_balances')->where('quantity', '>', 0)->where('quantity', '<=', 4)->exists(), 'no low-stock item');
    $this->assertTrue(DB::table('stock_records')->where('type', 'count')->where('status', 'draft')->exists(), 'no count waiting to be posted');

    // Money is integer rupiah: every non-integer column is a quantity, a rate or a percentage -----------------------------------------
    $fractional = DB::select("select table_name, column_name from information_schema.columns where table_schema = 'public'
        and data_type in ('numeric', 'real', 'double precision') and column_name not like '%quantity' and column_name not in ('ppn_rate', 'termin_percent')");
    expect($fractional)->toBe([]);
    foreach ([['invoices', 'total'], ['invoices', 'subtotal'], ['payments', 'cash_amount'], ['payment_deductions', 'amount'], ['stock_movements', 'value'],
        ['purchase_lines', 'unit_price'], ['project_items', 'unit_price']] as [$table, $column]) {
        expect(DB::selectOne('select data_type from information_schema.columns where table_name = ? and column_name = ?', [$table, $column])->data_type)->toBe('bigint');
    }

    // Company scope: every row that names a project carries that project's company ----------------------------------------------------
    foreach (['activity_log', 'attachments', 'deliveries', 'delivery_returns', 'documents', 'invoices', 'payments', 'project_items', 'purchases', 'stock_movements', 'stock_records'] as $table) {
        $this->assertSame(0, showcaseViolations("select 1 from {$table} t join projects p on p.id = t.project_id where t.company_id is distinct from p.company_id"), "{$table} breaks company scope");
    }
    expect(showcaseViolations('select 1 from delivery_lines l join deliveries d on d.id = l.delivery_id join project_items i on i.id = l.project_item_id where i.project_id <> d.project_id'))->toBe(0)
        ->and(showcaseViolations('select 1 from invoices i join company_bank_accounts b on b.id = i.bank_account_id where b.company_id <> i.company_id'))->toBe(0)
        ->and(showcaseViolations('select 1 from payments p join invoices i on i.id = p.invoice_id where i.company_id <> p.company_id or i.project_id <> p.project_id'))->toBe(0);

    // A second run is a no-op ------------------------------------------------------------------------------------------------------
    $before = showcaseRowCounts();
    $this->seed(ShowcaseSeeder::class);
    expect(showcaseRowCounts())->toBe($before);
})->group('T-DEMO-01');

test('T-DEMO-01 the showcase refuses a database that is not disposable, one without the demo, and one a run left half way', function () {
    // Production by APP_ENV (as the DemoSeeder test) and by the mark on the database (as T-DP-01): refused before anything is written.
    app()['env'] = 'production';
    expect(fn () => (new ShowcaseSeeder)->run())->toThrow(RuntimeException::class);
    app()['env'] = 'testing';

    DB::unprepared("do \$\$ begin execute format('comment on database %I is %L', current_database(), 'latansajogja:production'); end \$\$;");
    expect(fn () => (new ShowcaseSeeder)->run())->toThrow(RuntimeException::class, 'menolak')
        ->and(DB::table('companies')->count())->toBe(0);
    DB::unprepared("do \$\$ begin execute format('comment on database %I is %L', current_database(), null); end \$\$;");

    // It needs the demo's companies, and it does not guess when an earlier run stopped half way.
    expect(fn () => (new ShowcaseSeeder)->run())->toThrow(RuntimeException::class, 'DemoSeeder');
    Storage::fake('local');
    putenv('DEMO_PASSWORD=kata-sandi-demo-uji');
    $this->seed(DemoSeeder::class);
    putenv('DEMO_PASSWORD');
    Company::query()->create(['code' => 'C003', 'legal_name' => 'CV Setengah Jalan', 'legal_form' => 'CV', 'city' => 'Sleman']);
    expect(fn () => (new ShowcaseSeeder)->run())->toThrow(RuntimeException::class, 'berhenti di tengah jalan')
        ->and(DB::table('clients')->where('name', 'CV Karya Lama Sejati')->exists())->toBeFalse();
})->group('T-DEMO-01', 'T-DP-01');
