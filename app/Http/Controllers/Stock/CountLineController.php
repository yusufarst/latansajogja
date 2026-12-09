<?php

namespace App\Http\Controllers\Stock;

use App\Domain\Stock\Counting;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockRecord;
use App\Support\Tx;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A-STK-05 *Simpan hitungan*: the counted *total* of one product (a total, not a delta, so a repeated request is the
 * same state) and, the first time, the system quantity of that moment (BR-106). `counted_quantity: null` takes the
 * product back to *Belum dihitung*. The screen calls it after every change, so the answer is JSON.
 */
class CountLineController extends Controller
{
    public function update(Request $request, StockRecord $record, Product $product): JsonResponse
    {
        abort_unless($record->type === 'count', 404);
        $data = $request->validate([
            'counted_quantity' => ['present', 'nullable', 'string', 'regex:/^\d{1,11}(\.\d{1,3})?$/'],
        ], ['counted_quantity.regex' => __('projects.quantity_format')]);
        $user = $request->user();

        $saved = Tx::run(fn () => Counting::saveLine($record, $product->id, $data['counted_quantity'], $user));

        return response()->json($saved);
    }
}
