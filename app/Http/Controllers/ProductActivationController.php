<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Inertia\Inertia;

/** A-MD-08 and A-MD-18: a deactivated product leaves pickers and scans while existing records keep it. */
class ProductActivationController extends Controller
{
    public function destroy(Product $product): RedirectResponse
    {
        abort_unless($product->is_active, 409);
        $product->forceFill(['is_active' => false])->save();
        Activity::log('A-MD-08', $product, ['is_active' => [true, false]]);
        // The toast's Batalkan runs A-MD-18 (COMMON-STANDARD §5.4 undo).
        Inertia::flash('toast', ['type' => 'success', 'message' => Str::before(__('actions.A-MD-08.success'), ' Batalkan'), 'undo' => ['url' => "/products/{$product->id}/activate", 'action' => 'A-MD-18']]);

        return back(303);
    }

    public function store(Product $product): RedirectResponse
    {
        abort_if($product->is_active, 409);
        $product->forceFill(['is_active' => true])->save();
        Activity::log('A-MD-18', $product, ['is_active' => [false, true]]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('actions.A-MD-18.success')]);

        return back(303);
    }
}
