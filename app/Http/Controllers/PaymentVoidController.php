<?php

namespace App\Http\Controllers;

use App\Domain\Billing\Payments;
use App\Models\Payment;
use App\Support\Copy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** A-PAY-02 *Batalkan pembayaran* (BR-73): the payment is voided with a reason, its status recomputed and its proof kept. */
class PaymentVoidController extends Controller
{
    public function __invoke(Request $request, Payment $payment): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:500']], ['reason.*' => __('documents.reason_length')]);
        $voided = Payments::void($payment, trim($data['reason']), $request->user());
        Inertia::flash('toast', [
            'type' => 'success',
            'message' => Copy::action('A-PAY-02', 'success', ['status' => Payments::statusLabel($voided->invoice_id)]),
        ]);

        return redirect()->route('projects.billing', $voided->project_id, 303);
    }
}
