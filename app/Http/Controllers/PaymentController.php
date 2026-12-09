<?php

namespace App\Http\Controllers;

use App\Domain\Billing\Payments;
use App\Models\Invoice;
use App\Models\Payment;
use App\Support\Copy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * A-PAY-01 *Catat pembayaran* (BR-70–BR-74): one payment with its deductions and an optional proof, idempotent on its
 * `client_uuid`; see {@see Payments}. Payments have no edit route: a mistake is voided (A-PAY-02) and recorded again.
 */
class PaymentController extends Controller
{
    public function store(Request $request, Invoice $invoice): RedirectResponse
    {
        $data = $request->validate([
            'client_uuid' => ['required', 'uuid'],
            'received_date' => ['required', 'date_format:Y-m-d'],
            'cash_amount' => ['nullable', 'integer', 'min:0', 'max:999999999999999'],
            'method' => ['required', Rule::in(array_keys(Payment::METHOD_LABELS))],
            'bank_account_id' => ['nullable', 'integer'],
            'reference' => ['nullable', 'string', 'max:200'],
            'proof' => ['nullable', 'file'],
            'overpayment_confirmed' => ['sometimes', 'boolean'],
            'deductions' => ['nullable', 'array', 'max:20'],
            'deductions.*.type' => ['required', 'string', 'max:20'],
            'deductions.*.amount' => ['required', 'integer', 'min:1', 'max:999999999999999'],
            'deductions.*.reference' => ['nullable', 'string', 'max:100'],
        ], [
            'deductions.*.type.required' => __('billing.payment_deduction_type'),
            'deductions.*.amount.*' => __('billing.payment_deduction_amount'),
        ]);
        $reference = isset($data['reference']) ? trim($data['reference']) : '';

        [$payment] = Payments::record($invoice, [
            'client_uuid' => $data['client_uuid'],
            'received_date' => $data['received_date'],
            'cash_amount' => (int) ($data['cash_amount'] ?? 0),
            'method' => $data['method'],
            'bank_account_id' => isset($data['bank_account_id']) ? (int) $data['bank_account_id'] : null,
            'reference' => $reference === '' ? null : $reference,
            'overpayment_confirmed' => (bool) ($data['overpayment_confirmed'] ?? false),
            'deductions' => array_map(fn (array $d) => [
                'type' => $d['type'],
                'amount' => (int) $d['amount'],
                'reference' => isset($d['reference']) && trim($d['reference']) !== '' ? trim($d['reference']) : null,
            ], array_values($data['deductions'] ?? [])),
        ], $request->file('proof'), $request->user());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => Copy::action('A-PAY-01', 'success', ['status' => Payments::statusLabel($payment->invoice_id)]),
        ]);

        return $request->boolean('from_list') ? redirect()->back(303) : redirect()->route('projects.billing', $payment->project_id, 303);
    }
}
