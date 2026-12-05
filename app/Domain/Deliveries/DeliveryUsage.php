<?php

namespace App\Domain\Deliveries;

use App\Models\Delivery;

/**
 * The final documents that use a delivery: a BAST or BAPB whose scope includes it, and a final per-delivery invoice
 * (A-DLV-05, A-DLV-06). A delivery used by one cannot lose its receipt, and a handover cannot be cancelled; the user
 * cancels or revises that document first. BAST and BAPB arrive with S10 and per-delivery invoices with S11, and each
 * adds its query here; until then no document uses a delivery.
 */
final class DeliveryUsage
{
    /**
     * Labels such as `BAST 012/…` of the final documents that use the delivery.
     *
     * @return list<string>
     */
    public static function documents(Delivery $delivery): array
    {
        return [];
    }
}
