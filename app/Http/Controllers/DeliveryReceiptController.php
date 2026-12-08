<?php

namespace App\Http\Controllers;

use App\Domain\Deliveries\DeliveryReceipts;
use App\Models\Delivery;
use App\Support\BusinessDate;
use App\Support\Copy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** A-DLV-04 *Konfirmasi diterima* and A-DLV-05 *Batalkan konfirmasi diterima* (BR-52); see {@see DeliveryReceipts}. */
class DeliveryReceiptController extends Controller
{
    public function store(Request $request, Delivery $delivery): RedirectResponse
    {
        $data = $request->validate([
            'received_date' => ['required', 'date_format:Y-m-d'],
            'received_by' => ['required', 'string', 'max:200', 'not_regex:/^\s*$/'],
            'photo' => ['nullable', 'file'],
        ], ['received_by.*' => __('deliveries.recipient_required')]);
        if (BusinessDate::isFuture($data['received_date'])) {
            throw ValidationException::withMessages(['received_date' => __('deliveries.future_date')]);
        }
        DeliveryReceipts::confirm($delivery, $data, $request->file('photo'), $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-DLV-04', 'success')]);

        return redirect()->route('projects.deliveries', $delivery->project_id, 303);
    }

    public function destroy(Request $request, Delivery $delivery): RedirectResponse
    {
        DeliveryReceipts::undo($delivery, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-DLV-05', 'success')]);

        return redirect()->route('projects.deliveries', $delivery->project_id, 303);
    }
}
