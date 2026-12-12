<?php

namespace App\Http\Controllers;

use App\Domain\Purchases\SupplierPayments;
use App\Models\Purchase;
use App\Models\PurchasePayment;
use App\Support\Copy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * A-PUR-05 *Catat pembayaran ke supplier* (BR-81): one payment with an optional proof (a project upload, so only on a
 * project purchase), idempotent on its `client_uuid`; see {@see SupplierPayments}. There is no edit route: a mistake is
 * voided (A-PUR-06) and recorded again.
 */
class PurchasePaymentController extends Controller
{
    public function store(Request $request, Purchase $purchase): RedirectResponse
    {
        $data = $request->validate([
            'client_uuid' => ['required', 'uuid'],
            'paid_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999999'],
            'method' => ['required', Rule::in(array_keys(PurchasePayment::METHOD_LABELS))],
            'reference' => ['nullable', 'string', 'max:200'],
            'proof' => ['nullable', 'file'],
            'overpayment_confirmed' => ['sometimes', 'boolean'],
        ], [
            'amount.*' => __('purchases.payment_amount'),
            'method.*' => __('purchases.payment_method'),
        ]);
        $reference = isset($data['reference']) ? trim($data['reference']) : '';

        SupplierPayments::record($purchase, [
            'client_uuid' => $data['client_uuid'],
            'paid_date' => $data['paid_date'],
            'amount' => (int) $data['amount'],
            'method' => $data['method'],
            'reference' => $reference === '' ? null : $reference,
            'overpayment_confirmed' => (bool) ($data['overpayment_confirmed'] ?? false),
        ], $request->file('proof'), $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-PUR-05', 'success')]);

        return redirect()->route('purchases.show', $purchase, 303);
    }
}
