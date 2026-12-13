<?php

namespace App\Http\Controllers;

use App\Domain\Billing\PaymentReceipts;
use App\Models\Payment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * A-PAY-04 *Buat kuitansi pembayaran* (JOGJA-GAP-021): the Kuitansi Pembayaran draft of one active payment with cash,
 * idempotent on its `client_uuid`; a second request opens the existing draft or final. It records no money (BR-75); see
 * {@see PaymentReceipts}. The payment binds only inside the user's company scope (404 outside it).
 */
class PaymentReceiptController extends Controller
{
    public function __invoke(Request $request, Payment $payment): RedirectResponse
    {
        $data = $request->validate(['client_uuid' => ['required', 'uuid']]);
        [$document] = PaymentReceipts::create($payment, $data['client_uuid'], $request->user());

        return redirect()->route('documents.show', $document, 303);
    }
}
