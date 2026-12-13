<?php

namespace Tests\Support;

use App\Models\OpeningReceivable;
use App\Models\OpeningReceivableCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * Requests and fixtures of the opening-receivable tests (JOGJA-GAP-010, BR-76–BR-79), run through the HTTP layer of the
 * current Pest test. The default balance is a legacy receivable of Rp 7.500.000 for the client of the {@see DeliveryScenario}
 * project, effective 31 January 2026 and due 2 March 2026 (the tests run on 10 June 2026).
 */
final class OpeningReceivableActions
{
    /** @param  array<string, mixed>  $overrides */
    public static function body(DeliveryScenario $s, array $overrides = []): array
    {
        return [
            'client_uuid' => (string) Str::uuid(),
            'company_id' => $s->company->id,
            'client_id' => $s->project->client_id,
            'legacy_reference' => 'INV/2025/0042',
            'effective_date' => '2026-01-31',
            'amount' => 7_500_000,
            'due_date' => '2026-03-02',
            'notes' => 'Saldo awal dari pembukuan lama',
            ...$overrides,
        ];
    }

    /** @param  array<string, mixed>  $overrides */
    public static function record(array $overrides = [], ?DeliveryScenario $s = null): TestResponse
    {
        $s ??= test()->s;

        return test()->post('/opening-receivables', self::body($s, $overrides));
    }

    /** A recorded opening receivable taken from the first request that succeeds. @param  array<string, mixed>  $overrides */
    public static function make(array $overrides = [], ?DeliveryScenario $s = null): OpeningReceivable
    {
        self::record($overrides, $s)->assertSessionHasNoErrors();

        return OpeningReceivable::query()->latest('id')->firstOrFail();
    }

    /** @param  array<string, mixed>  $overrides */
    public static function collect(OpeningReceivable $receivable, array $overrides = []): TestResponse
    {
        return test()->post("/opening-receivables/{$receivable->id}/collections", [
            'client_uuid' => (string) Str::uuid(), 'received_date' => '2026-06-10', 'cash_amount' => 1_000_000, 'method' => 'tunai', ...$overrides,
        ]);
    }

    public static function lastCollection(): OpeningReceivableCollection
    {
        return OpeningReceivableCollection::query()->latest('id')->firstOrFail();
    }

    public static function void(OpeningReceivable $receivable, string $reason = 'Salah catat saldo awal piutang'): TestResponse
    {
        return test()->post("/opening-receivables/{$receivable->id}/void", ['reason' => $reason]);
    }

    public static function voidCollection(OpeningReceivableCollection $collection, string $reason = 'Salah catat pelunasan piutang awal'): TestResponse
    {
        return test()->post("/opening-receivable-collections/{$collection->id}/void", ['reason' => $reason]);
    }

    /** The row of the `opening_receivable_balances` view. */
    public static function balance(OpeningReceivable $receivable): object
    {
        return DB::table('opening_receivable_balances')->where('opening_receivable_id', $receivable->id)->sole();
    }
}
