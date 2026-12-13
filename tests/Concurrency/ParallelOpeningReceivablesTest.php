<?php

use App\Domain\Billing\OpeningReceivableCollections;
use App\Domain\Billing\OpeningReceivables;
use App\Models\OpeningReceivable;
use App\Models\OpeningReceivableCollection;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\DeliveryScenario;
use Tests\Support\ParallelRunner;

/*
 * Parallel requests against the opening-receivable row lock (docs/02 §9, BR-76–BR-79): a repeated key makes one record
 * or one collection, the same legacy reference is recorded once, the remainder is settled once, and a collection never
 * lands on a record that is being voided. The data is committed (separate processes must see it), so the schema is
 * rebuilt before and after each test.
 */

beforeEach(function () {
    Artisan::call('migrate:fresh', ['--force' => true]);
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make();
});

afterEach(function () {
    Artisan::call('migrate:fresh', ['--force' => true]);
});

/** @return array<string, mixed> */
function oarData(DeliveryScenario $s, array $overrides = []): array
{
    return ['client_uuid' => (string) Str::uuid(), 'company_id' => $s->company->id, 'client_id' => $s->project->client_id, 'project_id' => null,
        'legacy_reference' => 'INV/2025/0042', 'effective_date' => '2026-01-31', 'amount' => 7_500_000, 'due_date' => null, 'notes' => null, ...$overrides];
}

/** @return array<string, mixed> */
function collectionData(int $cash, ?string $uuid = null, array $overrides = []): array
{
    return ['client_uuid' => $uuid ?? (string) Str::uuid(), 'received_date' => '2026-06-10', 'cash_amount' => $cash, 'deduction_type' => null, 'deduction_amount' => 0,
        'method' => 'tunai', 'bank_account_id' => null, 'reference' => null, 'overpayment_confirmed' => false, ...$overrides];
}

function recorded(DeliveryScenario $s, array $overrides = []): OpeningReceivable
{
    return OpeningReceivables::record(oarData($s, $overrides), $s->owner)[0];
}

test('parallel requests with the same client_uuid record one opening receivable, draw one number and every request gets it', function () {
    // Repeated rounds widen the race: a request whose twin commits between its idempotency check and the duplicate-
    // reference rule must still get the recorded receivable, never "already recorded" (CI run on main, 2026-12-13).
    foreach (range(1, 8) as $round) {
        $data = oarData($this->s, ['legacy_reference' => "INV/2025/R{$round}"]);
        $make = fn () => OpeningReceivables::record($data, $this->s->owner)[0]->id;
        $outcome = ParallelRunner::run(['a' => $make, 'b' => $make, 'c' => $make]);
        $failed = array_filter($outcome, fn (array $o) => ! $o['ok']);
        expect($failed)->toBe([])->and(array_unique(array_column($outcome, 'result')))->toHaveCount(1)
            ->and(OpeningReceivable::query()->count())->toBe($round)
            ->and((int) DB::table('number_sequences')->where('number_code', 'PA')->value('last_value'))->toBe($round);
    }
})->group('T-OAR-01');

test('a twin request that commits between the idempotency check and the duplicate-reference rule is a replay, not a duplicate', function () {
    // Deterministic form of the race seen on CI: right after record() has looked for its client_uuid inside the
    // transaction and found nothing, the twin request commits the same receivable from another connection.
    config(['database.connections.twin' => config('database.connections.'.config('database.default'))]);
    $data = oarData($this->s, ['legacy_reference' => 'INV/2025/TWIN']);
    $injected = false;
    DB::listen(function ($query) use (&$injected, $data) {
        if ($injected || DB::transactionLevel() === 0 || ! str_contains($query->sql, 'from "opening_receivables"')
            || ! str_contains($query->sql, '"client_uuid" = ?')) {
            return;
        }
        $injected = true;
        DB::connection('twin')->table('opening_receivables')->insert([
            'company_id' => $data['company_id'], 'client_id' => $data['client_id'], 'project_id' => null,
            'number' => 'PA-TWIN-0001', 'legacy_reference' => $data['legacy_reference'], 'effective_date' => $data['effective_date'],
            'amount' => $data['amount'], 'due_date' => null, 'notes' => null, 'status' => 'active',
            'client_uuid' => $data['client_uuid'], 'created_by' => $this->s->owner->id,
        ]);
    });

    [$receivable, $created] = OpeningReceivables::record($data, $this->s->owner);
    DB::connection('twin')->disconnect();

    expect($injected)->toBeTrue()->and($created)->toBeFalse()->and($receivable->number)->toBe('PA-TWIN-0001')
        ->and(OpeningReceivable::query()->count())->toBe(1);
})->group('T-OAR-01');

test('two parallel records with the same legacy reference: one is recorded, the other is told it is a duplicate and draws no number', function () {
    $make = fn () => OpeningReceivables::record(oarData($this->s), $this->s->owner)[0]->id;
    $outcome = ParallelRunner::run(['a' => $make, 'b' => $make]);
    $ok = array_values(array_filter($outcome, fn ($o) => $o['ok']));
    $refused = array_values(array_filter($outcome, fn ($o) => ! $o['ok']));
    expect($ok)->toHaveCount(1)->and($refused)->toHaveCount(1)->and($refused[0]['errors'])->toHaveKey('legacy_reference')
        ->and(OpeningReceivable::query()->count())->toBe(1)->and((int) DB::table('number_sequences')->where('number_code', 'PA')->value('last_value'))->toBe(1);
})->group('T-OAR-01');

test('parallel collections with the same client_uuid make one collection', function () {
    $receivable = recorded($this->s);
    $uuid = (string) Str::uuid();
    $collect = fn () => OpeningReceivableCollections::record($receivable, collectionData(3_000_000, $uuid), $this->s->owner)[0]->id;
    $outcome = ParallelRunner::run(['a' => $collect, 'b' => $collect, 'c' => $collect]);
    expect(array_column($outcome, 'ok'))->toBe([true, true, true])->and(array_unique(array_column($outcome, 'result')))->toHaveCount(1)
        ->and(OpeningReceivableCollection::query()->where('client_uuid', $uuid)->count())->toBe(1)
        ->and((int) DB::table('opening_receivable_balances')->where('opening_receivable_id', $receivable->id)->value('settled'))->toBe(3_000_000);
})->group('T-OAR-02');

test('two parallel collections of the whole remainder: one settles it, the other must confirm an overpayment and is refused without', function () {
    $receivable = recorded($this->s);
    $collect = fn () => OpeningReceivableCollections::record($receivable, collectionData(7_500_000), $this->s->owner)[0]->id;
    $outcome = ParallelRunner::run(['a' => $collect, 'b' => $collect]);
    $ok = array_values(array_filter($outcome, fn ($o) => $o['ok']));
    $refused = array_values(array_filter($outcome, fn ($o) => ! $o['ok']));
    $balance = DB::table('opening_receivable_balances')->where('opening_receivable_id', $receivable->id)->first();
    expect($ok)->toHaveCount(1)->and($refused)->toHaveCount(1)->and($refused[0]['errors'])->toHaveKey('overpayment_confirmed')
        ->and(OpeningReceivableCollection::query()->count())->toBe(1)->and($balance->payment_status)->toBe('paid')->and((int) $balance->remaining)->toBe(0);
})->group('T-OAR-02');

test('a collection and the voiding of its opening receivable in parallel: a record is never void while a collection is active', function () {
    $receivable = recorded($this->s);
    $collect = fn () => OpeningReceivableCollections::record($receivable, collectionData(1_000_000), $this->s->owner)[0]->id;
    $void = fn () => OpeningReceivables::void($receivable, 'Salah catat saldo awal piutang', $this->s->owner)->id;
    $outcome = ParallelRunner::run(['c' => $collect, 'v' => $void]);
    $active = OpeningReceivableCollection::query()->where('status', 'active')->count();
    $status = $receivable->fresh()->status;
    expect(count(array_filter($outcome, fn ($o) => $o['ok'])))->toBe(1)
        ->and($status === 'void' ? $active : 0)->toBe(0)
        ->and($active === 1 ? $status : 'active')->toBe('active');
})->group('T-OAR-02');
