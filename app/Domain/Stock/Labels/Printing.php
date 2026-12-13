<?php

namespace App\Domain\Stock\Labels;

use App\Models\Product;
use App\Support\Copy;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Picqer\Barcode\Exceptions\BarcodeException;

/**
 * A-LBL-01 and A-DEV-03 (S-55, S-75): turns a print request into the labels to lay out, or says precisely why it cannot.
 *
 * Nothing here writes anything: a label is a view of the product master data (BR-107, BR-108), so printing creates no
 * record. The request is strict (ids and quantities are positive integers, nothing is guessed) and a code that cannot be
 * drawn at the minimum module width on the chosen paper is refused rather than squeezed (IS-21).
 *
 * A cell is `{product: ?int, name, code, digits: ?string, svg}`; the `svg` is built by {@see Barcodes} only.
 */
final class Printing
{
    /** Labels of one product in one print (a technical safeguard, not a business rule: docs/04 §8.13). */
    public const MAX_QUANTITY = 500;

    /** Labels in one print: 5.000 labels are about 15 MB of markup (docs/04 §8.13). */
    public const MAX_TOTAL = 5000;

    /** Products in one print; each also needs at least one label, so this never limits more than the total does. */
    public const MAX_ITEMS = 500;

    /** The longest `items` value: 500 entries of `{18 digits}:{3 digits}` and their commas. */
    public const MAX_ITEMS_LENGTH = 12000;

    /** The longest `?products=` list read by S-55; the rest is ignored. */
    public const MAX_PREFILL = 500;

    /**
     * The rules of both print actions; `items` is only present for A-LBL-01.
     *
     * @return array<string, list<ValidationRule|string>>
     */
    public static function rules(bool $withItems): array
    {
        return [
            'layout' => ['required', 'string', Rule::in(Layout::values())],
            'start' => ['nullable', 'integer', 'between:1,'.Layout::CELLS, 'prohibited_unless:layout,'.Layout::A4->value],
            ...($withItems ? ['items' => ['required', 'string', 'max:'.self::MAX_ITEMS_LENGTH]] : []),
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'layout.required' => __('labels.layout_required'),
            'layout.in' => __('labels.layout_invalid'),
            'layout.string' => __('labels.layout_invalid'),
            'start.integer' => Copy::fill(__('labels.start_invalid'), ['n' => Layout::CELLS]),
            'start.between' => Copy::fill(__('labels.start_invalid'), ['n' => Layout::CELLS]),
            'start.prohibited_unless' => Copy::fill(__('labels.start_invalid'), ['n' => Layout::CELLS]),
            'items.required' => __('labels.items_required'),
            'items.string' => __('labels.items_invalid'),
            'items.max' => __('labels.items_invalid'),
        ];
    }

    /**
     * The `{id}:{quantity},…` list: a positive integer id, a colon and a whole quantity from 1 to 500, each product once.
     *
     * @return list<array{id: int, quantity: int}>
     *
     * @throws ValidationException
     */
    public static function parse(string $items): array
    {
        $parsed = [];
        $seen = [];
        $total = 0;
        foreach (explode(',', $items) as $entry) {
            if (preg_match('/^([1-9]\d{0,17}):([1-9]\d{0,2})$/D', $entry, $m) !== 1) {
                // A quantity that is a number but out of range gets its own message; anything else is not a list.
                throw self::refuse(preg_match('/^[1-9]\d{0,17}:\d+$/D', $entry) === 1
                    ? Copy::fill(__('labels.quantity_range'), ['maks' => self::MAX_QUANTITY])
                    : __('labels.items_invalid'));
            }
            [$id, $quantity] = [(int) $m[1], (int) $m[2]];
            if ($quantity > self::MAX_QUANTITY) {
                throw self::refuse(Copy::fill(__('labels.quantity_range'), ['maks' => self::MAX_QUANTITY]));
            }
            if (isset($seen[$id])) {
                throw self::refuse(__('labels.duplicate'));
            }
            if (count($parsed) >= self::MAX_ITEMS) {
                throw self::refuse(Copy::fill(__('labels.too_many_items'), ['maks' => self::MAX_ITEMS]));
            }
            $seen[$id] = true;
            $total += $quantity;
            $parsed[] = ['id' => $id, 'quantity' => $quantity];
        }
        if ($total > self::MAX_TOTAL) {
            throw self::refuse(Copy::fill(__('labels.too_many_labels'), ['maks' => number_format(self::MAX_TOTAL, 0, ',', '.')]));
        }

        return $parsed;
    }

    /**
     * The labels of a print, one cell per label in the order given.
     *
     * @param  list<array{id: int, quantity: int}>  $items
     * @return list<array{product: ?int, name: string, code: string, digits: ?string, svg: string}>
     *
     * @throws ValidationException when a product is unknown or inactive, or its code cannot be drawn on this paper
     */
    public static function labels(array $items, Layout $layout): array
    {
        $products = Product::query()->whereIn('id', array_column($items, 'id'))->with('barcodes')->get()->keyBy('id');
        $labels = [];
        $errors = [];
        foreach ($items as $item) {
            $product = $products->get($item['id']);
            if ($product === null) {
                $errors[] = __('labels.missing');

                continue;
            }
            if (! $product->is_active) {
                $errors[] = Copy::fill(__('stock.inactive'), ['barang' => $product->name]);

                continue;
            }
            $cell = self::productCell($product, $layout, $error);
            if ($cell === null) {
                $errors[] = $error;

                continue;
            }
            // The same array for every label of the product: PHP shares it, so 500 labels cost one cell.
            array_push($labels, ...array_fill(0, $item['quantity'], $cell));
        }
        if ($errors !== []) {
            throw ValidationException::withMessages(['items' => array_values(array_unique($errors))]);
        }

        return $labels;
    }

    /**
     * The three labels of A-DEV-03: an EAN-13 with a leading zero, a UPC-A and an alphanumeric Code 128, so a person can
     * check the printer and the paper before a real run. They belong to no product.
     *
     * @return list<array{product: ?int, name: string, code: string, digits: ?string, svg: string}>
     */
    public static function samples(): array
    {
        $cells = [];
        foreach ([[Symbology::Ean13, '0012345678905'], [Symbology::UpcA, '036000291452'], [Symbology::Code128, 'Uji128-ABC']] as [$symbology, $value]) {
            $cells[] = [
                'product' => null,
                'name' => (string) __('labels.sample.'.$symbology->value),
                'code' => $value,
                'digits' => $symbology->printsDigits() ? $value : null,
                'svg' => Barcodes::render($symbology, $value)['svg'],
            ];
        }

        return $cells;
    }

    /**
     * What the print view lays out: A4 as sheets of 24 cells, the first one starting at `$start` (earlier cells are
     * `null`, the stickers already used); a roll as one label per page.
     *
     * @param  list<array{product: ?int, name: string, code: string, digits: ?string, svg: string}>  $labels
     * @return list<list<array{product: ?int, name: string, code: string, digits: ?string, svg: string}|null>>
     */
    public static function sheets(array $labels, int $start): array
    {
        return array_chunk([...array_fill(0, max(0, $start - 1), null), ...$labels], Layout::CELLS);
    }

    /**
     * The cell of one active product, or null with the reason in `$error`.
     *
     * @return array{product: ?int, name: string, code: string, digits: ?string, svg: string}|null
     */
    private static function productCell(Product $product, Layout $layout, ?string &$error = null): ?array
    {
        [$symbology, $value] = Barcodes::choose($product->code, $product->barcodes->pluck('barcode')->all());
        $values = ['barang' => $product->name, 'kode' => $value];
        try {
            $drawn = Barcodes::render($symbology, $value);
        } catch (BarcodeException) {
            $error = Copy::fill(__('labels.not_encodable'), $values);

            return null;
        }
        if ($drawn['symbol'] > $layout->maxSymbolModules()) {
            $error = Copy::fill(__('labels.too_long'), $values);

            return null;
        }

        return [
            'product' => $product->id,
            'name' => $product->name,
            'code' => $product->code,
            'digits' => $symbology->printsDigits() ? $value : null,
            'svg' => $drawn['svg'],
        ];
    }

    private static function refuse(string $message): ValidationException
    {
        return ValidationException::withMessages(['items' => $message]);
    }
}
