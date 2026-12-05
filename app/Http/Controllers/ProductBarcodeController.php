<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductBarcode;
use App\Support\Activity;
use App\Support\Copy;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** A-MD-10 Tautkan ke barang: an unknown scanned code becomes a barcode of an existing product (IS-11, BR-107). */
class ProductBarcodeController extends Controller
{
    public function store(Request $request, Product $product): JsonResponse|RedirectResponse
    {
        $request->merge(['code' => trim((string) $request->input('code'))]);
        $data = $request->validate(['code' => ['required', 'string', 'regex:/^[\x20-\x7E]{1,64}$/']], ['code.regex' => __('masterdata.barcode_format')]);
        $code = $data['code'];
        if (! $product->is_active) {
            throw ValidationException::withMessages(['code' => __('masterdata.product_inactive', ['barang' => $product->name])]);
        }
        $other = ProductBarcode::query()->where('barcode', $code)->first()?->product
            ?? Product::query()->whereRaw('lower(code) = lower(?)', [$code])->first();
        if ($other) {
            throw ValidationException::withMessages(['code' => __('masterdata.barcode_taken', ['barang' => $other->name])]);
        }

        try {
            DB::transaction(function () use ($product, $code, $request) {
                $barcode = $product->barcodes()->create(['barcode' => $code, 'created_by' => $request->user()->id]);
                Product::query()->whereKey($product->id)->update(['version' => DB::raw('version + 1'), 'updated_by' => $request->user()->id, 'updated_at' => now()]);
                Activity::log('A-MD-10', $product, ['barcodes' => [null, $barcode->barcode]]);
            });
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? null) !== '23505') {
                throw $e;
            }
            throw ValidationException::withMessages(['code' => __('masterdata.barcode_taken', ['barang' => __('errors.someone')])]);
        }

        $message = Copy::action('A-MD-10', 'success', ['kode' => $code, 'barang' => $product->name]);
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message, 'product' => ProductLookupController::result($product->fresh('barcodes'))], 201);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back(303);
    }
}
