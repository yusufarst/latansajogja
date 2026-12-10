<?php

use App\Domain\Stock\Counting;
use App\Domain\Stock\Issuing;
use App\Exceptions\InsufficientStock;
use App\Exceptions\StaleVersion;
use App\Models\Company;
use App\Models\Product;
use App\Models\StockRecord;
use App\Models\User;
use App\Support\Tx;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\ParallelRunner;
use Tests\Support\StockChecks;

/*
 * Parallel requests against the balance and record row locks (docs/02 §9, BR-103, BR-105, BR-106): the last unit goes
 * to exactly one issue, a repeated key makes one issue, one count posts once whoever asks, a posting and a line save
 * cannot both win with different numbers, and an issue and a posting cannot together take a balance below zero. The
 * data is committed (separate processes must see it), so the schema is rebuilt before and after each test.
 */

beforeEach(function () {
    Artisan::call('migrate:fresh', ['--force' => true]);
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->company = Company::factory()->create(['code' => 'C001', 'legal_name' => 'CV Contoh C001', 'city' => 'Yogyakarta']);
    $this->owner = User::factory()->owner()->create();
    $this->adjuster = User::factory()->admin([$this->company])->create(['can_stock_adjust' => true]);
    $this->actingAs($this->owner);
});

afterEach(function () {
    Artisan::call('migrate:fresh', ['--force' => true]);
});

function parProduct(string $name): Product
{
    return Product::factory()->create(['name' => $name, 'unit' => 'pcs', 'kind' => 'goods', 'track_stock' => true]);
}

/** @return array<string, mixed> the payload of a one-line issue */
function parIssue(int $companyId, int $productId, string $quantity, ?string $uuid = null): array
{
    return [
        'company_id' => $companyId, 'reason' => 'own_use', 'project_id' => null, 'note' => null, 'record_date' => '2026-06-10',
        'client_uuid' => $uuid ?? (string) Str::uuid(), 'lines' => [['product_id' => $productId, 'quantity' => $quantity]],
    ];
}

/** A draft count of the company with one counted line. */
function parCount(Company $company, User $user, Product $product, string $total): StockRecord
{
    $count = Tx::run(fn () => Counting::start(['company_id' => $company->id, 'scope' => 'all', 'product_ids' => [], 'client_uuid' => (string) Str::uuid()], $user));
    Tx::run(fn () => Counting::saveLine($count, $product->id, $total, $user));

    return $count->fresh();
}

function parBalance(Company $company, Product $product): string
{
    return (string) DB::table('stock_balances')->where('company_id', $company->id)->where('product_id', $product->id)->value('quantity');
}

test('two parallel issues for the last unit: exactly one succeeds and the other is refused with INSUFFICIENT_STOCK', function () {
    foreach (['Pulpen Satu', 'Pulpen Dua', 'Pulpen Tiga'] as $name) {
        $product = parProduct($name);
        StockChecks::stock($this->company, $product, '1', 2_000);
        $issue = fn () => Tx::run(fn () => Issuing::store(parIssue($this->company->id, $product->id, '1'), $this->owner))->id;

        $outcome = ParallelRunner::run(['a' => $issue, 'b' => $issue]);
        $ok = array_values(array_filter($outcome, fn ($o) => $o['ok']));
        $refused = array_values(array_filter($outcome, fn ($o) => ! $o['ok']));
        expect($ok)->toHaveCount(1)->and($refused)->toHaveCount(1)->and($refused[0]['class'])->toBe(InsufficientStock::class)
            ->and(parBalance($this->company, $product))->toBe('0.000')
            ->and(DB::table('stock_movements')->where('product_id', $product->id)->where('kind', 'issue')->count())->toBe(1);
    }
    // Only the winners drew a number, and the numbers have no gap.
    expect(StockRecord::query()->where('type', 'issue')->orderBy('sequence')->pluck('number')->all())
        ->toBe(['BK-C001-2026-0001', 'BK-C001-2026-0002', 'BK-C001-2026-0003']);
    StockChecks::ledgerBalanced();
})->group('T-STK-04');

test('parallel requests with the same client_uuid store one issue and every caller is answered with it', function () {
    $product = parProduct('Spidol Biru');
    StockChecks::stock($this->company, $product, '10', 1_500);
    $uuid = (string) Str::uuid();
    $request = fn () => (function () use ($product, $uuid) {
        $response = $this->post('/stock/issues', parIssue($this->company->id, $product->id, '3', $uuid));

        return [$response->getStatusCode(), session('inertia.flash_data.issueResult.record.number')];
    })();

    $outcome = ParallelRunner::run(['a' => $request, 'b' => $request, 'c' => $request]);
    expect(array_column($outcome, 'ok'))->toBe([true, true, true]);
    foreach ($outcome as $one) {
        expect($one['result'][0])->toBe(303)->and($one['result'][1])->toBe('BK-C001-2026-0001');
    }
    expect(StockRecord::query()->where('client_uuid', $uuid)->count())->toBe(1)
        ->and(DB::table('stock_movements')->where('kind', 'issue')->count())->toBe(1)
        ->and(parBalance($this->company, $product))->toBe('7.000');
    StockChecks::ledgerBalanced();
})->group('T-STK-04', 'T-SCAN-02');

test('parallel postings of one count by the same person post once and answer the others with the same record', function () {
    $product = parProduct('Kertas Folio');
    StockChecks::stock($this->company, $product, '10', 3_000);
    $count = parCount($this->company, $this->owner, $product, '7');
    $version = $count->version;
    $post = fn () => Tx::run(fn () => Counting::post($count, $version, $this->owner))['repeated'];

    $outcome = ParallelRunner::run(['a' => $post, 'b' => $post, 'c' => $post]);
    expect(array_column($outcome, 'ok'))->toBe([true, true, true]);
    $repeated = array_column($outcome, 'result');
    sort($repeated);
    expect($repeated)->toBe([false, true, true]);
    $posted = $count->fresh();
    expect($posted->status)->toBe('posted')->and($posted->number)->toBe('SO-C001-2026-0001')
        ->and(DB::table('stock_movements')->where('kind', 'count')->count())->toBe(1)
        ->and(parBalance($this->company, $product))->toBe('7.000')
        ->and(DB::table('number_sequences')->where('number_code', 'SO')->value('last_value'))->toBe(1);
    StockChecks::ledgerBalanced();

    // Finality in the database, from a later transaction and with no waiting (LJ-007): the lines are frozen for every
    // transaction except the one that posted the record, even within the posting second.
    expect(fn () => DB::transaction(fn () => DB::table('stock_record_lines')->where('stock_record_id', $count->id)->update(['counted_quantity' => '1'])))
        ->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => DB::table('stock_record_lines')->where('stock_record_id', $count->id)->delete()))->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => DB::table('stock_records')->where('id', $count->id)->delete()))->toThrow(QueryException::class);
})->group('T-STK-05');

test('two people posting the same count at once: one posts, the other gets a conflict', function () {
    $product = parProduct('Map Folio');
    StockChecks::stock($this->company, $product, '10', 3_000);
    $count = parCount($this->company, $this->owner, $product, '8');
    $version = $count->version;
    $by = fn (User $user) => fn () => Tx::run(fn () => Counting::post($count, $version, $user))['repeated'];

    $outcome = ParallelRunner::run(['owner' => $by($this->owner), 'adjuster' => $by($this->adjuster)]);
    $ok = array_values(array_filter($outcome, fn ($o) => $o['ok']));
    $refused = array_values(array_filter($outcome, fn ($o) => ! $o['ok']));
    expect($ok)->toHaveCount(1)->and($ok[0]['result'])->toBeFalse()->and($refused)->toHaveCount(1)->and($refused[0]['class'])->toBe(StaleVersion::class)
        ->and(StockRecord::query()->where('type', 'count')->where('status', 'posted')->count())->toBe(1)
        ->and(DB::table('stock_movements')->where('kind', 'count')->count())->toBe(1)
        ->and(parBalance($this->company, $product))->toBe('8.000');
    StockChecks::ledgerBalanced();
})->group('T-STK-05');

test('a posting and a line save at the same time never post numbers other than the ones that were saved', function () {
    foreach (range(1, 4) as $round) {
        $product = parProduct("Penghapus {$round}");
        StockChecks::stock($this->company, $product, '10', 1_000);
        $count = parCount($this->company, $this->owner, $product, '9');
        $version = $count->version;
        $post = fn () => Tx::run(fn () => Counting::post($count, $version, $this->owner))['repeated'];
        $save = fn () => Tx::run(fn () => Counting::saveLine($count, $product->id, '5', $this->owner))['counted'];

        $outcome = ParallelRunner::run(['post' => $post, 'save' => $save]);
        $fresh = $count->fresh();
        $line = $fresh->lines()->where('product_id', $product->id)->sole();
        if ($outcome['post']['ok']) {
            // The posting came first: it used the 9 that was saved, and the late save was refused.
            expect($outcome['save']['ok'])->toBeFalse()->and($outcome['save']['class'])->toBe(ValidationException::class)
                ->and($fresh->status)->toBe('posted')->and((string) $line->counted_quantity)->toBe('9.000')
                ->and(parBalance($this->company, $product))->toBe('9.000');
        } else {
            // The save came first and moved the version, so the posting of the old review is refused.
            expect($outcome['save']['ok'])->toBeTrue()->and($outcome['post']['class'])->toBe(StaleVersion::class)
                ->and($fresh->status)->toBe('draft')->and((string) $line->counted_quantity)->toBe('5.000')
                ->and(parBalance($this->company, $product))->toBe('10.000');
        }
    }
    StockChecks::ledgerBalanced();
})->group('T-STK-05');

test('an issue and a count posting for the same stock cannot together take a balance below zero', function () {
    foreach (range(1, 4) as $round) {
        $product = parProduct("Lakban {$round}");
        StockChecks::stock($this->company, $product, '5', 1_000);
        // The count found 2 of 5 on the shelf: the posting takes 3 away. The issue takes 4.
        $count = parCount($this->company, $this->owner, $product, '2');
        $version = $count->version;
        $post = fn () => Tx::run(fn () => Counting::post($count, $version, $this->owner))['repeated'];
        $issue = fn () => Tx::run(fn () => Issuing::store(parIssue($this->company->id, $product->id, '4'), $this->owner))->id;

        $outcome = ParallelRunner::run(['post' => $post, 'issue' => $issue]);
        $ok = array_filter($outcome, fn ($o) => $o['ok']);
        $refused = array_filter($outcome, fn ($o) => ! $o['ok']);
        expect($ok)->toHaveCount(1)->and($refused)->toHaveCount(1)->and(array_values($refused)[0]['class'])->toBe(InsufficientStock::class)
            ->and((float) parBalance($this->company, $product))->toBeGreaterThanOrEqual(0.0);
        // Whichever lost wrote nothing: no number drawn for it, no movement.
        $movements = DB::table('stock_movements')->where('product_id', $product->id)->whereIn('kind', ['issue', 'count'])->count();
        expect($movements)->toBe(1);
    }
    StockChecks::ledgerBalanced();
})->group('T-STK-05', 'T-STK-04');

test('LJ-007 the lines of a posted record are refused to any other transaction at once, with no waiting', function () {
    $product = parProduct('Penjepit Kertas');
    StockChecks::stock($this->company, $product, '10', 1_000);
    $change = [
        'update a line' => fn (int $recordId) => DB::table('stock_record_lines')->where('stock_record_id', $recordId)->update(['quantity' => '9.000', 'counted_quantity' => null]),
        'delete a line' => fn (int $recordId) => DB::table('stock_record_lines')->where('stock_record_id', $recordId)->delete(),
        'add a line' => fn (int $recordId) => DB::table('stock_record_lines')->insert(['stock_record_id' => $recordId, 'position' => 9, 'product_id' => null, 'quantity' => '1.000']),
        'delete the record' => fn (int $recordId) => DB::table('stock_records')->where('id', $recordId)->delete(),
    ];

    // A receipt (the setup above), an issue and a count: each is posted in its own transaction, which is committed
    // before the next statement, and a different transaction changes it within the same second.
    $issue = Tx::run(fn () => Issuing::store(parIssue($this->company->id, $product->id, '2'), $this->owner));
    $count = parCount($this->company, $this->owner, $product, '7');
    $version = $count->version;
    Tx::run(fn () => Counting::post($count, $version, $this->owner));
    $receipt = StockRecord::query()->where('type', 'receipt')->firstOrFail();

    foreach (['receipt' => $receipt, 'issue' => $issue, 'count' => $count] as $kind => $record) {
        $posted = DB::table('stock_records')->where('id', $record->id)->first();
        expect($posted->status)->toBe('posted')->and($posted->posted_txid)->not->toBeNull();
        foreach ($change as $what => $statement) {
            // "never": the trigger's message for the lines, or the record's for its deletion.
            expect(fn () => DB::transaction(fn () => $statement($record->id)))->toThrow(QueryException::class, 'never', "{$kind}: {$what}");
        }
    }
    // Nothing moved: every posted record still has its lines, and the ledger is as posted.
    expect(DB::table('stock_record_lines')->where('stock_record_id', $receipt->id)->value('quantity'))->toBe('10.000')
        ->and(DB::table('stock_record_lines')->where('stock_record_id', $issue->id)->value('quantity'))->toBe('2.000')
        ->and(parBalance($this->company, $product))->toBe('7.000');
    StockChecks::ledgerBalanced();

    // The stamp is the database's, never the application's: a posted record's stamp cannot be rewritten, and a cancelled
    // record keeps its lines frozen too.
    $stamp = DB::table('stock_records')->where('id', $issue->id)->value('posted_txid');
    expect(fn () => DB::transaction(fn () => DB::table('stock_records')->where('id', $issue->id)->update(['posted_txid' => 1])))->toThrow(QueryException::class);
    Tx::run(fn () => Issuing::cancel($issue->fresh(), 'Salah catat jumlah', $this->owner));
    expect(DB::table('stock_records')->where('id', $issue->id)->value('posted_txid'))->toBe($stamp)
        ->and(fn () => DB::transaction(fn () => $change['update a line']($issue->id)))->toThrow(QueryException::class);
})->group('T-SEC-04', 'T-STK-04', 'T-STK-05');

test('LJ-007 a separate process started right after the posting cannot change the posted lines either', function () {
    $product = parProduct('Staples Besar');
    StockChecks::stock($this->company, $product, '10', 1_000);
    $issue = Tx::run(fn () => Issuing::store(parIssue($this->company->id, $product->id, '3'), $this->owner));

    $attempt = fn () => (function () use ($issue) {
        try {
            DB::transaction(fn () => DB::table('stock_record_lines')->where('stock_record_id', $issue->id)->update(['quantity' => '1.000']));
        } catch (QueryException) {
            return 'refused';
        }

        return 'changed';
    })();
    $outcome = ParallelRunner::run(['a' => $attempt, 'b' => $attempt]);

    expect(array_column($outcome, 'result'))->toBe(['refused', 'refused'])
        ->and(DB::table('stock_record_lines')->where('stock_record_id', $issue->id)->value('quantity'))->toBe('3.000');
})->group('T-SEC-04', 'T-STK-04');

