<?php

namespace App\Http\Controllers;

use App\Domain\Purchases\SupplierPayments;
use App\Models\PurchasePayment;
use App\Support\Copy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** A-PUR-06 *Batalkan pembayaran supplier* (BR-81): the payment is voided with a reason, the status recomputed, the proof kept. */
class PurchasePaymentVoidController extends Controller
{
    public function __invoke(Request $request, PurchasePayment $supplierPayment): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'between:10,500']], ['reason.*' => __('documents.reason_length')]);
        $reason = trim($data['reason']);
        if (mb_strlen($reason) < 10) {
            throw ValidationException::withMessages(['reason' => __('documents.reason_length')]);
        }
        $voided = SupplierPayments::void($supplierPayment, $reason, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-PUR-06', 'success')]);

        return redirect()->route('purchases.show', $voided->purchase_id, 303);
    }
}
