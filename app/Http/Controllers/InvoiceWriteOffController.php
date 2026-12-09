<?php

namespace App\Http\Controllers;

use App\Domain\Billing\Payments;
use App\Models\Invoice;
use App\Support\Copy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * A-PAY-03 *Hapuskan sisa piutang*: the owner writes the remaining receivable off (BR-72). No money is recorded as
 * received; the amount is reported as a loss. `expected` is the remainder the owner saw (see {@see Payments::writeOff()}).
 */
class InvoiceWriteOffController extends Controller
{
    public function __invoke(Request $request, Invoice $invoice): RedirectResponse
    {
        $data = $request->validate([
            'client_uuid' => ['required', 'uuid'],
            'expected' => ['nullable', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
            'received_date' => ['nullable', 'date_format:Y-m-d'],
        ], ['reason.*' => __('documents.reason_length')]);
        Payments::writeOff($invoice, $data['client_uuid'], isset($data['expected']) ? (int) $data['expected'] : null, trim($data['reason']), $data['received_date'] ?? null, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-PAY-03', 'success')]);

        return $request->boolean('from_list') ? redirect()->back(303) : redirect()->route('projects.billing', $invoice->project_id, 303);
    }
}
