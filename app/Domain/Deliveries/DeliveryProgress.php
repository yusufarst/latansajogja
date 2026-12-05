<?php

namespace App\Domain\Deliveries;

use App\Models\Delivery;
use App\Models\ProjectItem;
use Brick\Math\BigDecimal;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Delivery quantities (docs/03 §5 *Item progress*; BR-51). The delivered quantity of a project item is the quantity
 * on non-cancelled deliveries (drafts included, so two drafts cannot claim the same remainder) less the quantity of
 * posted returns. Quantities are never summed across items (BR-16). The invariant itself is enforced by the actions
 * under the project row lock; this class only reads.
 */
final class DeliveryProgress
{
    /**
     * Net delivered quantity per item; an item with no non-cancelled delivery line is absent.
     *
     * @param  list<int>  $itemIds
     * @return array<int, string> Item ID => decimal string with 3 places.
     */
    public static function delivered(array $itemIds, ?int $exceptDeliveryId = null): array
    {
        if ($itemIds === []) {
            return [];
        }
        $rows = DB::table('delivery_lines as l')
            ->join('deliveries as d', 'd.id', '=', 'l.delivery_id')
            ->leftJoinSub(self::returnedPerLine(), 'r', 'r.delivery_line_id', '=', 'l.id')
            ->whereIn('l.project_item_id', $itemIds)
            ->where('d.status', '<>', 'cancelled')
            ->when($exceptDeliveryId !== null, fn ($q) => $q->where('d.id', '<>', $exceptDeliveryId))
            ->groupBy('l.project_item_id')
            ->selectRaw('l.project_item_id as item_id, sum(l.quantity) as quantity, coalesce(sum(r.quantity), 0) as returned')
            ->get();

        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->item_id] = (string) BigDecimal::of((string) $row->quantity)->minus((string) $row->returned)->toScale(3);
        }

        return $out;
    }

    /**
     * Items any delivery line points at, even a cancelled one: such an item cannot be deleted (BR-15; the key is
     * restricted).
     *
     * @param  list<int>  $itemIds
     * @return array<int, true>
     */
    public static function referenced(array $itemIds): array
    {
        if ($itemIds === []) {
            return [];
        }

        return DB::table('delivery_lines')->whereIn('project_item_id', $itemIds)->distinct()->pluck('project_item_id')
            ->mapWithKeys(fn ($id) => [(int) $id => true])->all();
    }

    /**
     * Per project item still to deliver: quantity − net delivered, never below zero (BR-51).
     *
     * @param  Collection<int, ProjectItem>|iterable<ProjectItem>  $items
     * @return array<int, string> Item ID => decimal string with 3 places.
     */
    public static function remaining(iterable $items, ?int $exceptDeliveryId = null): array
    {
        $list = collect($items)->keyBy('id');
        $delivered = self::delivered($list->keys()->map(fn ($id) => (int) $id)->all(), $exceptDeliveryId);
        $out = [];
        foreach ($list as $id => $item) {
            $left = BigDecimal::of((string) $item->quantity)->minus($delivered[(int) $id] ?? '0');
            $out[(int) $id] = (string) ($left->isNegative() ? BigDecimal::zero() : $left)->toScale(3);
        }

        return $out;
    }

    /**
     * Quantity already returned per delivery line from posted returns.
     *
     * @param  list<int>  $lineIds
     * @return array<int, string>
     */
    public static function returned(array $lineIds): array
    {
        if ($lineIds === []) {
            return [];
        }

        return self::returnedPerLine()->whereIn('rl.delivery_line_id', $lineIds)->get()
            ->mapWithKeys(fn ($row) => [(int) $row->delivery_line_id => (string) BigDecimal::of((string) $row->quantity)->toScale(3)])->all();
    }

    /** Whether the delivery has a posted return. */
    public static function hasPostedReturn(Delivery $delivery): bool
    {
        return DB::table('delivery_returns')->where('delivery_id', $delivery->id)->where('status', 'posted')->exists();
    }

    private static function returnedPerLine(): Builder
    {
        return DB::table('delivery_return_lines as rl')
            ->join('delivery_returns as rt', 'rt.id', '=', 'rl.delivery_return_id')
            ->where('rt.status', 'posted')
            ->groupBy('rl.delivery_line_id')
            ->selectRaw('rl.delivery_line_id, sum(rl.quantity) as quantity');
    }
}
