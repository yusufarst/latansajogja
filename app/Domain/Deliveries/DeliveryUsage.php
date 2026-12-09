<?php

namespace App\Domain\Deliveries;

use App\Domain\Documents\DocumentScope;
use App\Models\Delivery;
use App\Models\Document;

/**
 * The final documents that use a delivery: a BAST or BAPB whose scope includes it, and a final per-delivery invoice
 * (A-DLV-05, A-DLV-06). A delivery used by one cannot lose its receipt, and a handover cannot be cancelled; the user
 * cancels or revises that document first. BAST and BAPB (S10) are answered from the scope table; per-delivery invoices
 * arrive with S11 and add their query here.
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
        return DocumentScope::finalCovering($delivery->id)
            ->map(fn (Document $document) => $document->type.' '.$document->printedNumber())->values()->all();
    }
}
