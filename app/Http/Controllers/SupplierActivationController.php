<?php

namespace App\Http\Controllers;

use App\Models\Supplier;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Inertia\Inertia;

/** A-MD-06 and A-MD-17: a deactivated supplier leaves pickers while existing records keep it. */
class SupplierActivationController extends Controller
{
    public function destroy(Supplier $supplier): RedirectResponse
    {
        abort_unless($supplier->is_active, 409);
        $supplier->forceFill(['is_active' => false])->save();
        Activity::log('A-MD-06', $supplier, ['is_active' => [true, false]]);
        // The toast's Batalkan runs A-MD-17 (COMMON-STANDARD §5.4 undo).
        Inertia::flash('toast', ['type' => 'success', 'message' => Str::before(__('actions.A-MD-06.success'), ' Batalkan'), 'undo' => ['url' => "/suppliers/{$supplier->id}/activate", 'action' => 'A-MD-17']]);

        return back(303);
    }

    public function store(Supplier $supplier): RedirectResponse
    {
        abort_if($supplier->is_active, 409);
        $supplier->forceFill(['is_active' => true])->save();
        Activity::log('A-MD-17', $supplier, ['is_active' => [false, true]]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('actions.A-MD-17.success')]);

        return back(303);
    }
}
