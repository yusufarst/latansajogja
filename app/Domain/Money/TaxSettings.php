<?php

namespace App\Domain\Money;

use App\Models\CompanyTaxSetting;

/** The tax values a document uses (BR-20, BR-23); frozen into the snapshot when the document is finalized. */
final readonly class TaxSettings
{
    public function __construct(
        public bool $isPkp,
        /** Percent with up to 2 decimals, as a string: "12.00". */
        public string $rate,
        public int $numerator,
        public int $denominator,
        /** `half_up` or `down`. */
        public string $rounding,
    ) {}

    public static function fromModel(CompanyTaxSetting $setting): self
    {
        return new self($setting->is_pkp, (string) $setting->ppn_rate, $setting->dpp_numerator, $setting->dpp_denominator, $setting->rounding);
    }

    public static function nonPkp(): self
    {
        return new self(false, '0.00', 1, 1, 'half_up');
    }

    /** @return array{is_pkp: bool, ppn_rate: string, dpp_numerator: int, dpp_denominator: int, rounding: string} */
    public function toArray(): array
    {
        return [
            'is_pkp' => $this->isPkp,
            'ppn_rate' => $this->rate,
            'dpp_numerator' => $this->numerator,
            'dpp_denominator' => $this->denominator,
            'rounding' => $this->rounding,
        ];
    }
}
