<?php

namespace App\Domain\Deliveries;

use App\Domain\Documents\DocumentScope;
use App\Models\Delivery;
use App\Models\Document;
use App\Models\Invoice;
use Illuminate\Support\Facades\DB;

/**
 * The final documents that use a delivery: a BAST or BAPB whose scope includes it, and a final per-delivery invoice
 * (A-DLV-05, A-DLV-06). A delivery used by one cannot lose its receipt, and a handover cannot be cancelled; the user
 * cancels or revises that document first. BAST and BAPB (S10) are answered from the scope table; per-delivery invoices
 * (S11) from `invoice_deliveries`.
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
        $labels = DocumentScope::finalCovering($delivery->id)
            ->map(fn (Document $document) => $document->type.' '.$document->printedNumber())->values()->all();
        // S11 (BR-60): a per-delivery invoice that counts (a draft reserves the delivery, a final one bills it).
        $invoices = Invoice::query()->where('invoices.status', '<>', 'void')
            ->whereIn('invoices.id', DB::table('invoice_deliveries')->where('delivery_id', $delivery->id)->select('invoice_id'))->orderBy('invoices.id')->get();
        foreach ($invoices as $invoice) {
            $number = Document::query()->where('source_type', 'invoice')->where('source_id', $invoice->id)->whereIn('type', ['INV', 'NOTA'])
                ->whereNotNull('number')->orderBy('id')->value('number');
            $labels[] = $number === null ? 'Tagihan '.$invoice->label().' (draf)' : ($invoice->layout === 'nota' ? 'NOTA ' : 'INV ').$number;
        }

        return $labels;
    }
}
