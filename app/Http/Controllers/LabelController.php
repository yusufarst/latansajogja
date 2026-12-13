<?php

namespace App\Http\Controllers;

use App\Domain\Stock\Labels\Barcodes;
use App\Domain\Stock\Labels\Layout;
use App\Domain\Stock\Labels\Printing;
use App\Models\Product;
use App\Models\StockRecord;
use App\Models\StockRecordLine;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S-55 *Cetak label* (A-LBL-02): opens empty, with chosen products (`?products=`, from S-53, S-44) or with the lines of a
 * posted receipt (`?receipt=`, from S-45). It only reads: what is printed is a view of the product master data (BR-108),
 * so nothing is saved here or by A-LBL-01.
 */
class LabelController extends Controller
{
    public function create(Request $request): Response
    {
        $user = $request->user();
        $record = null;
        $source = null;
        $wanted = [];

        if ($request->query->has('receipt')) {
            // A receipt in scope and still standing; anything else is 404, like any record out of scope.
            $id = self::positiveId($request->query('receipt'));
            $record = $id === null ? null : StockRecord::query()->visibleTo($user)
                ->where('type', 'receipt')->where('status', 'posted')->whereKey($id)->first();
            abort_if($record === null, 404);
            $source = 'receipt';
            $wanted = $this->receiptQuantities($record);
        } elseif ($request->query->has('products')) {
            $source = 'products';
            foreach (self::ids($request->query('products')) as $id) {
                $wanted[$id] = 1;
            }
        }

        $products = $wanted === [] ? collect() : Product::query()->whereIn('id', array_keys($wanted))->with('barcodes')->get()->keyBy('id');
        $lines = [];
        $skipped = [];
        foreach ($wanted as $id => $quantity) {
            $product = $products->get($id);
            if ($product === null) {
                continue;
            }
            if (! $product->is_active) {
                $skipped[] = $product->name;

                continue;
            }
            [$symbology, $value] = Barcodes::choose($product->code, $product->barcodes->pluck('barcode')->all());
            $lines[] = [
                'no' => count($lines) + 1,
                'quantity' => $quantity,
                'product' => [
                    ...$product->only(['id', 'code', 'name', 'unit']),
                    'photo_url' => $product->photoUrl('thumb'),
                    'symbology' => $symbology->value,
                    'barcode' => $value,
                ],
            ];
        }

        return Inertia::render('labels/create', [
            'lines' => $lines,
            'source' => $source,
            'record' => $record === null ? null : ['id' => $record->id, 'number' => $record->number],
            'skipped' => $skipped,
            'limits' => ['quantity' => Printing::MAX_QUANTITY, 'total' => Printing::MAX_TOTAL, 'cells' => Layout::CELLS],
        ]);
    }

    /**
     * The labels a posted receipt asks for: each product's received quantities added up and rounded up to whole labels
     * (2,5 pcs = 3 labels), at least 1, at most 500. Lines that went straight to the client (*Masuk stok* off) put
     * nothing on a shelf and free-text lines have no product, so neither gets a label.
     *
     * @return array<int, int> product id => labels, in the order of the lines
     */
    private function receiptQuantities(StockRecord $record): array
    {
        $sums = [];
        $lines = StockRecordLine::query()->where('stock_record_id', $record->id)->whereNotNull('product_id')
            ->where(fn ($w) => $w->whereNull('purchase_line_id')
                ->orWhereHas('purchaseLine', fn ($p) => $p->where('into_stock', true)))
            ->orderBy('position')->orderBy('id')->get(['product_id', 'quantity']);
        foreach ($lines as $line) {
            $sums[$line->product_id] = BigDecimal::of($sums[$line->product_id] ?? '0')->plus((string) $line->quantity);
        }

        return array_map(
            fn (BigDecimal $sum) => max(1, min(Printing::MAX_QUANTITY, $sum->toScale(0, RoundingMode::Up)->toInt())),
            $sums,
        );
    }

    /**
     * The ids of a `?products=1,2,3` value: positive whole numbers only, each once in the order given; anything else is
     * ignored, and only the first 500 count.
     *
     * @return list<int>
     */
    private static function ids(mixed $value): array
    {
        if (! is_string($value)) {
            return [];
        }
        $ids = [];
        foreach (explode(',', substr($value, 0, Printing::MAX_ITEMS_LENGTH)) as $token) {
            $id = self::positiveId($token);
            if ($id !== null && ! in_array($id, $ids, true)) {
                $ids[] = $id;
            }
            if (count($ids) >= Printing::MAX_PREFILL) {
                break;
            }
        }

        return $ids;
    }

    private static function positiveId(mixed $value): ?int
    {
        return is_string($value) && preg_match('/^[1-9]\d{0,17}$/D', $value) === 1 ? (int) $value : null;
    }
}
