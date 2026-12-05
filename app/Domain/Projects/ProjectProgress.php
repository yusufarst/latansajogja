<?php

namespace App\Domain\Projects;

/**
 * Item progress (docs/03-DATABASE.md §5): per project item the quantity in non-cancelled deliveries less posted
 * returns, and the invoiced quantity. Quantities are never summed across items (BR-16). Deliveries arrive with S9 and
 * invoices with S11; until then nothing is delivered or invoiced.
 */
final class ProjectProgress
{
    /** @var array{delivered: array<int, string>, invoiced: array<int, string>}|null Test seam until S9 and S11 exist. */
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

        return [];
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
