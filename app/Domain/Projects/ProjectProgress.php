<?php

namespace App\Domain\Projects;

use App\Domain\Deliveries\DeliveryProgress;

/**
 * Item progress (docs/03-DATABASE.md §5): per project item the quantity in non-cancelled deliveries less posted
 * returns ({@see DeliveryProgress}, S9), and the invoiced quantity (S11: nothing is invoiced before then). Quantities
 * are never summed across items (BR-16).
 */
final class ProjectProgress
{
    /** @var array{delivered: array<int, string>, invoiced: array<int, string>}|null Test seam for the facts of later slices. */
    private static ?array $fake = null;

    /**
     * Pretends quantities were delivered or invoiced (tests only); pass nothing to stop pretending.
     *
     * @param  array<int, string>|null  $delivered
     * @param  array<int, string>  $invoiced
     */
    public static function fake(?array $delivered = null, array $invoiced = []): void
    {
        self::$fake = $delivered === null ? null : ['delivered' => $delivered, 'invoiced' => $invoiced];
    }

    /**
     * @param  list<int>  $itemIds
     * @return array<int, string> Delivered quantity per item ID (decimal strings); items without deliveries are absent.
     */
    public static function delivered(array $itemIds): array
    {
        if (self::$fake !== null) {
            return array_intersect_key(self::$fake['delivered'], array_flip($itemIds));
        }

        return DeliveryProgress::delivered($itemIds);
    }

    /**
     * Items a delivery line refers to (even a cancelled delivery's): they cannot be deleted (BR-15).
     *
     * @param  list<int>  $itemIds
     * @return array<int, true>
     */
    public static function referenced(array $itemIds): array
    {
        return self::$fake !== null
            ? array_intersect_key(array_map(fn () => true, self::$fake['delivered']), array_flip($itemIds))
            : DeliveryProgress::referenced($itemIds);
    }

    /**
     * @param  list<int>  $itemIds
     * @return array<int, string> Invoiced quantity per item ID; items never invoiced are absent.
     */
    public static function invoiced(array $itemIds): array
    {
        if (self::$fake !== null) {
            return array_intersect_key(self::$fake['invoiced'], array_flip($itemIds));
        }

        return [];
    }
}
