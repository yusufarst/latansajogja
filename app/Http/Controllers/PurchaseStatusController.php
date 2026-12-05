<?php

namespace App\Http\Controllers;

use App\Models\Purchase;
use App\Support\Activity;
use App\Support\Copy;
use App\Support\Tx;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** A-PUR-03 *Tandai dipesan* (BR-80): a *Draf* purchase with at least one line becomes *Dipesan*. */
class PurchaseStatusController extends Controller
{
    public function ordered(Request $request, Purchase $purchase): RedirectResponse
    {
        $user = $request->user();
        Tx::run(function () use ($purchase, $user): void {
            /** @var Purchase $locked */
            $locked = Purchase::query()->whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages(['purchase' => __('purchases.not_draft')]);
            }
            if (! $locked->lines()->exists()) {
                throw ValidationException::withMessages(['purchase' => Copy::action('A-PUR-03', 'disabled_reason')]);
            }
            $locked->status = 'ordered';
            $locked->save();
            Activity::log('A-PUR-03', $locked, ['status' => ['draft', 'ordered']],
                companyId: $locked->company_id, projectId: $locked->project_id, userId: $user->id);
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-PUR-03', 'success')]);

        return redirect()->route('purchases.show', $purchase, 303);
    }
}
