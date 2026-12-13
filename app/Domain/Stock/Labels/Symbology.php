<?php

namespace App\Domain\Stock\Labels;

/** What a label's barcode encodes (BR-108): the manufacturer barcode as EAN-13 or UPC-A, otherwise the product code. */
enum Symbology: string
{
    case Ean13 = 'ean13';
    case UpcA = 'upca';
    case Code128 = 'code128';

    /** The name shown on S-55 (*EAN-13 0012345678905*, *Code 128*). */
    public function label(): string
    {
        return match ($this) {
            self::Ean13 => 'EAN-13',
            self::UpcA => 'UPC-A',
            self::Code128 => 'Code 128',
        };
    }

    /** EAN-13 and UPC-A print their digits under the bars. */
    public function printsDigits(): bool
    {
        return $this !== self::Code128;
    }
}
