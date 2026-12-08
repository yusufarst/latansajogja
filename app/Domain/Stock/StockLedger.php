<?php

namespace App\Domain\Stock;

use App\Exceptions\InsufficientStock;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * The only writer of `stock_movements` and `stock_balances` (docs/02-ARCHITECTURE.md §8; BR-100–BR-103). Every call
 * runs inside the caller's transaction after `lock()`, which takes the balance rows in ascending product order
 * (lock order 6 of docs/02 §9). A balance always equals the sum of its movements.
 */
final class StockLedger
{
    /**
     * Locks the balances of the given products for one company, creating empty ones first (BR-100).
     *
     * @param  list<int>  $productIds
     */
    public static function lock(int $companyId, array $productIds): void
    {
        self::inTransaction();
        $ids = array_values(array_unique(array_map('intval', $productIds)));
        sort($ids);
        if ($ids === []) {
            return;
        }
        foreach ($ids as $id) {
            DB::insert('insert into stock_balances (company_id, product_id) values (?, ?) on conflict do nothing', [$companyId, $id]);
        }
        DB::select(
            'select product_id from stock_balances where company_id = ? and product_id = any(?::bigint[]) order by product_id for update',
            [$companyId, '{'.implode(',', $ids).'}'],
        );
    }

    /**
     * Products whose locked balance would go below zero after removing the given quantities, while the company blocks
     * negative stock (BR-103).
     *
     * @param  array<int, string>  $quantities  product ID => quantity to remove
     * @return list<array{product_id: int, name: string, unit: string, available: string, needed: string}>
     */
    public static function shortages(int $companyId, array $quantities): array
    {
        if ($quantities === [] || self::negativeAllowed($companyId)) {
            return [];
        }
        $rows = DB::table('stock_balances')->join('products', 'products.id', '=', 'stock_balances.product_id')
            ->where('stock_balances.company_id', $companyId)->whereIn('stock_balances.product_id', array_keys($quantities))
            ->get(['stock_balances.product_id', 'stock_balances.quantity', 'products.name', 'products.unit'])->keyBy('product_id');
        $short = [];
        foreach ($quantities as $productId => $needed) {
            $row = $rows->get($productId);
            $available = $row ? (string) $row->quantity : '0';
            if (BigDecimal::of($available)->minus($needed)->isNegative()) {
                $short[] = [
                    'product_id' => (int) $productId,
                    'name' => $row->name ?? (string) DB::table('products')->where('id', $productId)->value('name'),
                    'unit' => $row->unit ?? (string) DB::table('products')->where('id', $productId)->value('unit'),
                    'available' => $available,
                    'needed' => (string) BigDecimal::of($needed)->toScale(3),
                ];
            }
        }

        return $short;
    }

    public static function negativeAllowed(int $companyId): bool
    {
        return (bool) DB::table('companies')->where('id', $companyId)->value('stock_negative_allowed');
    }

    /**
     * Receives a quantity (BR-104): at its own cost, which becomes the last cost and clears *HPP belum lengkap*;
     * without a cost at the current average, else the last cost, else 0 flagged, leaving the last cost as it is.
     *
     * @param  array{stock_record_line_id?: int, delivery_line_id?: int, delivery_return_line_id?: int}  $source
     * @return array{id: int, value: int, incomplete: bool}
     */
    public static function receive(string $kind, array $source, int $companyId, int $productId, string $quantity, ?int $unitCost, string $businessDate, ?int $userId, ?int $projectId = null): array
    {
        $balance = self::balance($companyId, $productId);
        if ($unitCost !== null) {
            $value = Valuation::amount($quantity, $unitCost);
            $incomplete = false;
        } else {
            ['value' => $value, 'incomplete' => $incomplete] = Valuation::addition((string) $balance->quantity, (int) $balance->value, self::lastCost($balance), $quantity);
        }
        $after = BigDecimal::of((string) $balance->quantity)->plus($quantity);
        self::apply($companyId, $productId, $quantity, $value, [
            'last_cost' => $unitCost ?? self::lastCost($balance),
            'cost_incomplete' => $unitCost !== null ? $after->isNegative() : ((bool) $balance->cost_incomplete || $incomplete),
        ]);

        return ['id' => self::move($kind, $source, $companyId, $productId, $quantity, $value, $businessDate, $userId, $projectId, $incomplete), 'value' => $value, 'incomplete' => $incomplete];
    }

    /**
     * Removes a quantity at moving-average value (BR-102). Refused with INSUFFICIENT_STOCK when the balance would go
     * below zero while the company blocks negative stock (BR-103).
     *
     * @param  array{stock_record_line_id?: int, delivery_line_id?: int, delivery_return_line_id?: int}  $source
     * @return array{id: int, value: int, incomplete: bool} the positive value removed
     */
    public static function decrease(string $kind, array $source, int $companyId, int $productId, string $quantity, string $businessDate, ?int $userId, ?int $projectId = null, ?int $reverses = null): array
    {
        $balance = self::balance($companyId, $productId);
        $after = BigDecimal::of((string) $balance->quantity)->minus($quantity);
        if ($after->isNegative() && ! self::negativeAllowed($companyId)) {
            throw new InsufficientStock(self::shortages($companyId, [$productId => $quantity]));
        }
        ['value' => $value, 'incomplete' => $incomplete] = Valuation::removal((string) $balance->quantity, (int) $balance->value, self::lastCost($balance), $quantity);
        self::apply($companyId, $productId, '-'.$quantity, -$value, [
            'cost_incomplete' => (bool) $balance->cost_incomplete || $incomplete || $after->isNegative(),
        ]);

        return [
            'id' => self::move($kind, $source, $companyId, $productId, '-'.$quantity, -$value, $businessDate, $userId, $projectId, $incomplete, $reverses),
            'value' => $value,
            'incomplete' => $incomplete,
        ];
    }

    /**
     * Puts a quantity back at a value that is already decided (a return: its share of what the delivery removed, so a
     * returned unit comes back at the value it was issued with; BR-54, BR-102). A value of an issue that had no cost
     * history stays flagged *HPP belum lengkap*.
     *
     * @param  array{stock_record_line_id?: int, delivery_line_id?: int, delivery_return_line_id?: int}  $source
     * @return array{id: int, value: int, incomplete: bool}
     */
    public static function increase(string $kind, array $source, int $companyId, int $productId, string $quantity, int $value, string $businessDate, ?int $userId, ?int $projectId = null, bool $incomplete = false): array
    {
        self::balance($companyId, $productId);
        self::apply($companyId, $productId, $quantity, $value, $incomplete ? ['cost_incomplete' => true] : []);

        return ['id' => self::move($kind, $source, $companyId, $productId, $quantity, $value, $businessDate, $userId, $projectId, $incomplete), 'value' => $value, 'incomplete' => $incomplete];
    }

    /**
     * Puts back exactly what a decrease removed (cancelling an issue, a delivery or a return; BR-102), as a new
     * movement that names the one it reverses.
     *
     * @param  array{stock_record_line_id?: int, delivery_line_id?: int, delivery_return_line_id?: int}  $source
     */
    public static function reverse(int $movementId, string $kind, array $source, string $businessDate, ?int $userId): int
    {
        $original = DB::table('stock_movements')->where('id', $movementId)->first();
        if ($original === null) {
            throw new LogicException("Unknown stock movement {$movementId}.");
        }
        $quantity = (string) BigDecimal::of((string) $original->quantity)->negated();
        $value = -(int) $original->value;
        $balance = self::balance((int) $original->company_id, (int) $original->product_id);
        if (BigDecimal::of((string) $balance->quantity)->plus($quantity)->isNegative() && ! self::negativeAllowed((int) $original->company_id)) {
            throw new InsufficientStock(self::shortages((int) $original->company_id, [(int) $original->product_id => (string) BigDecimal::of($quantity)->negated()]));
        }
        self::apply((int) $original->company_id, (int) $original->product_id, $quantity, $value, []);

        return self::move($kind, $source, (int) $original->company_id, (int) $original->product_id, $quantity, $value, $businessDate, $userId,
            $original->project_id === null ? null : (int) $original->project_id, (bool) $original->cost_incomplete, $movementId);
    }

    /** Sets the last cost from the latest active receipt line with a cost (BR-102), after a receipt is cancelled. */
    public static function refreshLastCost(int $companyId, int $productId): void
    {
        $cost = DB::table('stock_record_lines as l')->join('stock_records as r', 'r.id', '=', 'l.stock_record_id')
            ->where('r.company_id', $companyId)->where('r.type', 'receipt')->where('r.status', 'posted')
            ->where('l.product_id', $productId)->whereNotNull('l.unit_cost')
            ->orderByDesc('r.posted_at')->orderByDesc('l.id')->value('l.unit_cost');
        DB::table('stock_balances')->where('company_id', $companyId)->where('product_id', $productId)
            ->update(['last_cost' => $cost === null ? null : (int) $cost, 'updated_at' => now()]);
    }

    private static function balance(int $companyId, int $productId): object
    {
        self::inTransaction();
        $row = DB::table('stock_balances')->where('company_id', $companyId)->where('product_id', $productId)->first();
        if ($row === null) {
            throw new LogicException('Lock the balance with StockLedger::lock() first.');
        }

        return $row;
    }

    private static function lastCost(object $balance): ?int
    {
        return $balance->last_cost === null ? null : (int) $balance->last_cost;
    }

    /** @param  array<string, mixed>  $extra */
    private static function apply(int $companyId, int $productId, string $quantity, int $value, array $extra): void
    {
        DB::table('stock_balances')->where('company_id', $companyId)->where('product_id', $productId)->update([
            'quantity' => DB::raw('quantity + '.BigDecimal::of($quantity)->toScale(3)),
            'value' => DB::raw('value + ('.$value.')'),
            ...$extra,
            'updated_at' => now(),
        ]);
    }

    /** @param  array{stock_record_line_id?: int, delivery_line_id?: int, delivery_return_line_id?: int}  $source */
    private static function move(string $kind, array $source, int $companyId, int $productId, string $quantity, int $value, string $businessDate, ?int $userId, ?int $projectId, bool $incomplete, ?int $reverses = null): int
    {
        return (int) DB::table('stock_movements')->insertGetId([
            'company_id' => $companyId,
            'product_id' => $productId,
            'occurred_at' => now(),
            'business_date' => $businessDate,
            'kind' => $kind,
            'quantity' => (string) BigDecimal::of($quantity)->toScale(3),
            'value' => $value,
            'stock_record_line_id' => $source['stock_record_line_id'] ?? null,
            'delivery_line_id' => $source['delivery_line_id'] ?? null,
            'delivery_return_line_id' => $source['delivery_return_line_id'] ?? null,
            'project_id' => $projectId,
            'reverses_movement_id' => $reverses,
            'cost_incomplete' => $incomplete,
            'created_by' => $userId,
        ]);
    }

    private static function inTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('StockLedger runs inside the caller\'s transaction.');
        }
    }
}
