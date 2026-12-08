<?php

namespace App\Domain\Deliveries;

use App\Domain\Stock\StockLedger;
use App\Models\Delivery;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * The stock side of a goods delivery (BR-53, BR-102, BR-103): the *Dari stok* lines issue stock when the Surat Jalan
 * is finalized, a cancelled delivery puts exactly that stock back, and *Langsung dari pemasok* lines move no stock.
 * Every method runs inside the caller's transaction under the lock order of docs/02 §9: the balances are locked in
 * ascending product order by {@see StockLedger::lock()}.
 */
final class DeliveryStock
{
    /**
     * The lines drawn from stock, with their product, ordered by product and then position.
     *
     * @return list<array{id: int, product_id: int, quantity: string}>
     */
    public static function lines(Delivery $delivery): array
    {
        return DB::table('delivery_lines as l')->join('project_items as i', 'i.id', '=', 'l.project_item_id')
            ->where('l.delivery_id', $delivery->id)->where('l.source', 'stock')
            ->orderBy('i.product_id')->orderBy('l.position')->orderBy('l.id')
            ->get(['l.id', 'i.product_id', 'l.quantity'])
            ->map(fn ($r) => ['id' => (int) $r->id, 'product_id' => (int) $r->product_id, 'quantity' => (string) BigDecimal::of((string) $r->quantity)->toScale(3)])
            ->all();
    }

    /**
     * The quantity to issue per product.
     *
     * @return array<int, string>
     */
    public static function needed(Delivery $delivery): array
    {
        $needed = [];
        foreach (self::lines($delivery) as $line) {
            $needed[$line['product_id']] = (string) BigDecimal::of($needed[$line['product_id']] ?? '0')->plus($line['quantity'])->toScale(3);
        }

        return $needed;
    }

    /** Locks the balances of the products this delivery issues (lock order 6, ascending product). */
    public static function lock(Delivery $delivery): void
    {
        StockLedger::lock($delivery->company_id, array_keys(self::needed($delivery)));
    }

    /**
     * Products that cannot cover the delivery while negative stock is blocked (BR-103). Reads the balances as they
     * stand; callers that decide lock them first.
     *
     * @return list<array{product_id: int, name: string, unit: string, available: string, needed: string}>
     */
    public static function shortages(Delivery $delivery): array
    {
        return StockLedger::shortages($delivery->company_id, self::needed($delivery));
    }

    /**
     * Issues every *Dari stok* line at moving-average value on the send date, with the delivery line as the source
     * (BR-102). Returns the movements written.
     */
    public static function issue(Delivery $delivery, User $user): int
    {
        $written = 0;
        foreach (self::lines($delivery) as $line) {
            StockLedger::decrease('delivery', ['delivery_line_id' => $line['id']], $delivery->company_id, $line['product_id'],
                $line['quantity'], $delivery->send_date->toDateString(), $user->id, $delivery->project_id);
            $written++;
        }

        return $written;
    }

    /**
     * Puts back, exactly, every movement this delivery wrote and that no earlier cancellation reversed (BR-53). The
     * movements are new rows that name the one they reverse.
     */
    public static function cancel(Delivery $delivery, User $user, string $businessDate): int
    {
        $moves = DB::table('stock_movements as m')->join('delivery_lines as l', 'l.id', '=', 'm.delivery_line_id')
            ->where('l.delivery_id', $delivery->id)->where('m.kind', 'delivery')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('stock_movements as r')->whereColumn('r.reverses_movement_id', 'm.id'))
            ->orderBy('m.product_id')->orderBy('m.id')->get(['m.id', 'm.delivery_line_id']);
        foreach ($moves as $move) {
            StockLedger::reverse((int) $move->id, 'delivery_cancel', ['delivery_line_id' => (int) $move->delivery_line_id], $businessDate, $user->id);
        }

        return $moves->count();
    }
}
