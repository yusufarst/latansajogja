<?php

namespace App\Domain\Projects;

/**
 * The facts the next-step rules read for one project (docs/05-FLOWS.md §3), gathered by {@see ProjectStateBuilder}
 * from a handful of grouped queries. Facts of later slices (documents, deliveries, invoices, payments, pack) keep their
 * neutral defaults until those tables exist.
 */
final readonly class ProjectState
{
    /**
     * @param  'draft'|'final'|null  $quotation  The Penawaran of the project, if any.
     * @param  array{quantity: string, unit: string, name: string}|null  $remaining  The first item with quantity left to deliver.
     * @param  int|null  $overdueDays  For an unsettled billed invoice: days past due (0 when not overdue).
     * @param  int  $deliveredItems  Items (goods and services) with nothing left to deliver or hand over, drafts included.
     */
    public function __construct(
        public bool $closed = false,
        public int $itemCount = 0,
        public bool $serviceOnly = false,
        public ?string $quotation = null,
        public bool $hasClientOrder = false,
        public bool $draftDelivery = false,
        public ?string $shortItem = null,
        public bool $purchaseWaiting = false,
        public ?array $remaining = null,
        public bool $sentNotReceived = false,
        public bool $needsInvoice = false,
        public bool $draftInvoice = false,
        public int $packMissing = 0,
        public bool $finalNotBilled = false,
        public bool $unsettled = false,
        public ?int $overdueDays = null,
        public bool $overpaid = false,
        public bool $checksPass = false,
        public int $deliveredItems = 0,
        /** Invoices of the project that count (not void), drafts included. */
        public int $invoiceCount = 0,
        /** An invoice is final and every final one is billed and settled (rule 12–14 have nothing left). */
        public bool $billingDone = false,
    ) {}
}
