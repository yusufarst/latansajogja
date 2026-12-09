<?php

namespace Tests\Support;

use App\Models\Company;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * Shared requests and checks of the stock issue and count tests (S12), run through the HTTP layer of the current Pest
 * test. Opening stock goes through *Terima barang* like a user's would, so every balance has its movements.
 */
final class StockChecks
{
    /** Opening stock for a product of the company: `quantity` worth `quantity × cost`. */
    public static function stock(Company $company, Product $product, string $quantity, int $cost): void
    {
        test()->post('/stock/receipts', [
            'company_id' => $company->id, 'source' => 'opening', 'record_date' => '2026-06-09', 'client_uuid' => (string) Str::uuid(),
            'lines' => [['product_id' => $product->id, 'quantity' => $quantity, 'unit_cost' => $cost]],
        ])->assertSessionHasNoErrors();
    }

    /**
     * @param  list<array{product_id: int, quantity: string}>  $lines
     * @param  array<string, mixed>  $overrides
     */
    public static function issue(Company $company, array $lines, array $overrides = []): TestResponse
    {
        return test()->post('/stock/issues', [
            'company_id' => $company->id, 'reason' => 'own_use', 'record_date' => '2026-06-10',
            'client_uuid' => (string) Str::uuid(), 'lines' => $lines, ...$overrides,
        ]);
    }

    public static function balance(Company $company, Product $product): object
    {
        return DB::table('stock_balances')->where('company_id', $company->id)->where('product_id', $product->id)->first()
            ?? (object) ['quantity' => '0.000', 'value' => 0, 'last_cost' => null, 'cost_incomplete' => false];
    }

    /** BR-100: every balance equals the sum of its movements. */
    public static function ledgerBalanced(): void
    {
        foreach (DB::select('select b.quantity, b.value, coalesce(sum(m.quantity), 0) as mq, coalesce(sum(m.value), 0) as mv
            from stock_balances b left join stock_movements m on m.company_id = b.company_id and m.product_id = b.product_id
            group by b.company_id, b.product_id, b.quantity, b.value') as $r) {
            expect((string) $r->quantity)->toBe(number_format((float) $r->mq, 3, '.', ''))->and((int) $r->value)->toBe((int) $r->mv);
        }
    }

    /** BR-83: the value of the stock issued to a project, net of cancellations (a positive figure is a cost). */
    public static function projectIssueCost(int $projectId): int
    {
        return -(int) DB::table('stock_movements')->where('project_id', $projectId)->whereIn('kind', ['issue', 'issue_cancel'])->sum('value');
    }
}
