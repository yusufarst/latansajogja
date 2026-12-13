<?php

namespace App\Domain\Stock\Labels;

/**
 * The paper of a print run (COMMON-STANDARD IS-21, BR-108): an A4 sheet of 24 labels (3 × 8, 70 × 37 mm, the common
 * sticker sheet) or one label per row on a 58 or 80 mm thermal roll.
 */
enum Layout: string
{
    case A4 = 'a4';
    case Roll58 = 'roll58';
    case Roll80 = 'roll80';

    /** Labels on one A4 sheet. */
    public const CELLS = 24;

    public function isSheet(): bool
    {
        return $this === self::A4;
    }

    /** The CSS `size` of one printed page. */
    public function pageSize(): string
    {
        return match ($this) {
            self::A4 => 'A4',
            self::Roll58 => '58mm 35mm',
            self::Roll80 => '80mm 35mm',
        };
    }

    /**
     * The widest barcode symbol, in modules and without its quiet zones, that prints at the minimum module width
     * ({@see Barcodes::MODULE_MM}) on this paper; a longer code is refused, never squeezed (IS-21).
     *
     * A4: a cell is 70 mm wide and the barcode with its quiet zones keeps 2 mm clear on each side, so 66 mm = 200
     * modules, 180 of them symbol. Rolls: what the printer can reach (48 mm of a 58 mm roll, 72 mm of an 80 mm roll);
     * the quiet zones may lie on the blank margin of the paper, which is as white as they need to be.
     */
    public function maxSymbolModules(): int
    {
        return match ($this) {
            self::A4 => 180,
            self::Roll58 => 145,
            self::Roll80 => 218,
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $layout) => $layout->value, self::cases());
    }
}
