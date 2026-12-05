<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductBarcode;
use App\Support\Listing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A-MD-09 Cari atau pindai barang. A scanned `code` matches the exact barcode, then the exact product code; never a
 * fuzzy match (IS-07, IS-13). Typed `q` (at least 2 characters) lists up to 20 active candidates.
 */
class ProductLookupController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required_without:q', 'nullable', 'string', 'max:64'],
            'q' => ['required_without:code', 'nullable', 'string', 'min:2', 'max:100'],
        ]);

        if (($data['code'] ?? null) !== null) {
            $code = trim($data['code']);
            $product = ProductBarcode::query()->where('barcode', $code)->first()?->product
                ?? Product::query()->whereRaw('lower(code) = lower(?)', [$code])->first();

            return response()->json(['code' => $code, 'match' => $product ? self::result($product->load('barcodes')) : null]);
        }

        $like = Listing::like($data['q']);
        $results = Product::query()->active()->with('barcodes')
            ->where(fn ($w) => $w->whereRaw('lower(name) like ?', [$like])->orWhereRaw('lower(code) like ?', [$like])
                ->orWhereHas('barcodes', fn ($b) => $b->whereRaw('lower(barcode) like ?', [$like])))
            ->orderByRaw('lower(name)')->limit(20)->get();

        return response()->json(['results' => $results->map(fn (Product $p) => self::result($p))->values()]);
    }

    /** @return array<string, mixed> */
    public static function result(Product $product): array
    {
        return [
            ...$product->only(['id', 'kind', 'code', 'name', 'unit', 'default_price', 'track_stock', 'is_active']),
            'barcodes' => $product->barcodes->pluck('barcode')->all(),
            'thumb_url' => $product->photoUrl('thumb'),
        ];
    }
}
