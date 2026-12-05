<?php

namespace App\Domain\Money;

/** Document totals in integer rupiah (BR-22). `dpp` is null when no PPN applies. */
final readonly class TaxResult
{
    public function __construct(
        public int $subtotal,
        public ?int $dpp,
        public int $ppn,
        public int $total,
        /** Print the *DPP nilai lain* line only when the factor is not 1 (docs/09-DOCUMENTS.md §3). */
        public bool $showsDpp,
    ) {}

    /** @return array{subtotal: int, dpp: int|null, ppn: int, total: int, shows_dpp: bool} */
    public function toArray(): array
    {
        return ['subtotal' => $this->subtotal, 'dpp' => $this->dpp, 'ppn' => $this->ppn, 'total' => $this->total, 'shows_dpp' => $this->showsDpp];
    }
}
