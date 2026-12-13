<?php

namespace App\Domain\Stock\Labels;

use Picqer\Barcode\Barcode;
use Picqer\Barcode\Exceptions\BarcodeException;
use Picqer\Barcode\Exceptions\InvalidCharacterException;
use Picqer\Barcode\Types\TypeCode128;
use Picqer\Barcode\Types\TypeEan13;
use Picqer\Barcode\Types\TypeInterface;
use Picqer\Barcode\Types\TypeUpcA;

/**
 * BR-108 and IS-21: which barcode a label carries and how it is drawn.
 *
 * The bar pattern comes from picqer; the SVG is built here from that pattern so that its `viewBox` is in modules, every
 * bar is an absolute `<rect>` in those units and the quiet zones are inside the viewBox. The physical size follows from
 * the module width: 0,33 mm, bars 40 modules (13,2 mm) high, a quiet zone of 10 modules on each side.
 */
final class Barcodes
{
    /** The narrowest module that scans reliably from an office or label printer (T-LBL-01). */
    public const MODULE_MM = 0.33;

    public const QUIET_MODULES = 10;

    public const BAR_MODULES = 40;

    public static function isEan13(string $value): bool
    {
        return preg_match('/^\d{13}$/D', $value) === 1 && self::checkDigit(substr($value, 0, 12)) === (int) $value[12];
    }

    public static function isUpcA(string $value): bool
    {
        return preg_match('/^\d{12}$/D', $value) === 1 && self::checkDigit(substr($value, 0, 11)) === (int) $value[11];
    }

    /**
     * The barcode of a product label: the first manufacturer barcode (in the order stored) that is a valid EAN-13 or
     * UPC-A, otherwise the product code as Code 128. Any other barcode is a code of the maker's own and is not printed.
     *
     * @param  list<string>  $barcodes
     * @return array{0: Symbology, 1: string}
     */
    public static function choose(string $code, array $barcodes): array
    {
        foreach ($barcodes as $barcode) {
            if (self::isEan13($barcode)) {
                return [Symbology::Ean13, $barcode];
            }
            if (self::isUpcA($barcode)) {
                return [Symbology::UpcA, $barcode];
            }
        }

        return [Symbology::Code128, $code];
    }

    /**
     * The inline SVG of one barcode, its width in modules with the quiet zones (`modules`) and without them (`symbol`).
     *
     * @return array{svg: string, modules: int, symbol: int}
     *
     * @throws BarcodeException when the value cannot be encoded (a character Code 128 does not have)
     */
    public static function render(Symbology $symbology, string $value): array
    {
        $bars = self::encode($symbology, $value);

        $x = self::QUIET_MODULES;
        $rects = '';
        foreach ($bars->getBars() as $bar) {
            if ($bar->isBar() && $bar->getWidth() > 0) {
                $rects .= '<rect x="'.$x.'" y="0" width="'.$bar->getWidth().'" height="'.self::BAR_MODULES.'"/>';
            }
            $x += $bar->getWidth();
        }
        $symbol = $x - self::QUIET_MODULES;
        $modules = $x + self::QUIET_MODULES;
        $widthMm = number_format($modules * self::MODULE_MM, 2, '.', '');
        $heightMm = number_format(self::BAR_MODULES * self::MODULE_MM, 2, '.', '');
        // Only numbers and escaped text go into the markup; this string is printed unescaped by the print view.
        $name = e($symbology->label().' '.$value);

        $svg = '<svg class="label-barcode" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="'.$name.'"'
            .' data-symbology="'.e($symbology->value).'" data-value="'.e($value).'"'
            .' width="'.$widthMm.'mm" height="'.$heightMm.'mm" viewBox="0 0 '.$modules.' '.self::BAR_MODULES.'"'
            .' shape-rendering="crispEdges"><g fill="#000">'.$rects.'</g></svg>';

        return ['svg' => $svg, 'modules' => $modules, 'symbol' => $symbol];
    }

    /**
     * The bar pattern of a value. Code 128 is limited to printable ASCII: the generator would quietly draw other
     * characters as something that does not scan back to the code, and a label that does not scan is worse than none.
     *
     * @throws BarcodeException
     */
    private static function encode(Symbology $symbology, string $value): Barcode
    {
        if ($symbology === Symbology::Code128 && preg_match('/^[\x20-\x7E]+$/D', $value) !== 1) {
            throw new InvalidCharacterException('Code 128 here encodes printable ASCII only.');
        }

        return self::type($symbology)->getBarcode($value);
    }

    private static function type(Symbology $symbology): TypeInterface
    {
        return match ($symbology) {
            Symbology::Ean13 => new TypeEan13,
            Symbology::UpcA => new TypeUpcA,
            Symbology::Code128 => new TypeCode128,
        };
    }

    /** The GS1 check digit of the data digits (EAN-13 and UPC-A alike): the last data digit weighs 3, the one before it 1, and so on. */
    private static function checkDigit(string $digits): int
    {
        $sum = 0;
        for ($i = strlen($digits) - 1, $weight = 3; $i >= 0; $i--, $weight = 4 - $weight) {
            $sum += (int) $digits[$i] * $weight;
        }

        return (10 - $sum % 10) % 10;
    }
}
