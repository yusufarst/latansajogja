<?php

namespace App\Http\Controllers;

use App\Domain\Billing\OpeningReceivableCollections;
use App\Domain\Billing\OpeningReceivables;
use App\Models\OpeningReceivable;
use App\Models\Payment;
use App\Support\Copy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * A-OAR-03 *Catat pelunasan piutang awal* (BR-78): money received for an opening receivable, with at most one deduction,
 * idempotent on its `client_uuid`; see {@see OpeningReceivableCollections}. No edit route: a mistake is voided (A-OAR-04).
 */
class OpeningReceivableCollectionController extends Controller
{
    public function store(Request $request, OpeningReceivable $openingReceivable): RedirectResponse
    {
        $data = $request->validate([
            'client_uuid' => ['required', 'uuid'],
            'received_date' => ['required', 'date_format:Y-m-d'],
            'cash_amount' => ['nullable', 'integer', 'min:0', 'max:999999999999999'],
            'method' => ['required', Rule::in(array_keys(Payment::METHOD_LABELS))],
            'bank_account_id' => ['nullable', 'integer'],
            'reference' => ['nullable', 'string', 'max:200'],
            'overpayment_confirmed' => ['sometimes', 'boolean'],
            'deduction_type' => ['nullable', 'string', 'max:20'],
            'deduction_amount' => ['nullable', 'integer', 'min:0', 'max:999999999999999'],
        ], [
            'method.*' => __('billing.opening_method'),
            'deduction_amount.*' => __('billing.payment_deduction_amount'),
        ]);
        $reference = isset($data['reference']) ? trim($data['reference']) : '';
        $type = isset($data['deduction_type']) && trim($data['deduction_type']) !== '' ? trim($data['deduction_type']) : null;

        [$collection] = OpeningReceivableCollections::record($openingReceivable, [
            'client_uuid' => $data['client_uuid'],
            'received_date' => $data['received_date'],
            'cash_amount' => (int) ($data['cash_amount'] ?? 0),
            'deduction_type' => $type,
            'deduction_amount' => (int) ($data['deduction_amount'] ?? 0),
            'method' => $data['method'],
            'bank_account_id' => isset($data['bank_account_id']) ? (int) $data['bank_account_id'] : null,
            'reference' => $reference === '' ? null : $reference,
            'overpayment_confirmed' => (bool) ($data['overpayment_confirmed'] ?? false),
        ], $request->user());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => Copy::action('A-OAR-03', 'success', ['status' => OpeningReceivables::statusLabel($collection->opening_receivable_id)]),
        ]);

        return redirect()->route('opening-receivables.show', $collection->opening_receivable_id, 303);
    }
}
