<?php

namespace App\Domain\Billing;

use App\Domain\Money\TaxResult;
use App\Enums\TaxMode;

/**
 * What an invoice would bill right now (BR-60, BR-62): its kind, the termin it takes, the tax mode applied, the
 * totals of BR-22 and the lines. Computed from live data; stored only when a draft is saved (its reservation, BR-61)
 * and frozen when the invoice is finalized.
 */
final readonly class InvoicePlan
{
    /**
     * @param  list<array{project_item_id: int|null, description: string, specification: string|null, quantity: string, unit: string, unit_price: int, amount: int}>  $lines
     * @param  list<int>  $deliveryIds
     */
    public function __construct(
        public string $kind,
        public ?int $terminNo,
        public ?string $terminPercent,
        public ?int $terminAmount,
        public TaxMode $taxMode,
        public TaxResult $totals,
        public array $lines,
        public array $deliveryIds,
        /** The termin that completes the project value and so takes the exact remainder (BR-60). */
        public bool $completing = false,
        /** An earlier invoice of the project was taxed under another tax version than this one (BR-23): a warning. */
        public bool $mixedTax = false,
    ) {}

    public function total(): int
    {
        return $this->totals->total;
    }

    /** The invoice columns this plan sets (never the identity or the dates). @return array<string, mixed> */
    public function attributes(): array
    {
        return [
            'kind' => $this->kind,
            'termin_no' => $this->terminNo,
            'termin_percent' => $this->terminPercent,
            'termin_amount' => $this->terminAmount,
            'tax_mode' => $this->taxMode->value,
            'subtotal' => $this->totals->subtotal,
            'dpp' => $this->totals->dpp,
            'ppn' => $this->totals->ppn,
            'total' => $this->totals->total,
        ];
    }
}
