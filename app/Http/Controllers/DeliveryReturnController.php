<?php

namespace App\Http\Controllers;

use App\Domain\Deliveries\DeliveryReturns;
use App\Models\Delivery;
use App\Models\DeliveryReturn;
use App\Support\BusinessDate;
use App\Support\Copy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** A-DLV-08 *Catat retur* (BR-54): see {@see DeliveryReturns}. The result panel offers *Buat Surat Jalan* for the replacement. */
class DeliveryReturnController extends Controller
{
    public function store(Request $request, Delivery $delivery): RedirectResponse
    {
        $data = $request->validate([
            'return_date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', Rule::in(array_keys(DeliveryReturn::REASON_LABELS))],
            'note' => ['nullable', 'string', 'max:1000'],
            'client_uuid' => ['required', 'uuid'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.delivery_line_id' => ['required', 'integer', 'distinct'],
            'lines.*.quantity' => ['required', 'string', 'regex:/^\d{1,11}(\.\d{1,3})?$/'],
        ], [
            'lines.required' => __('deliveries.return_no_lines'),
            'lines.*.quantity.regex' => __('projects.quantity_format'),
        ]);
        if (BusinessDate::isFuture($data['return_date'])) {
            throw ValidationException::withMessages(['return_date' => __('deliveries.future_date')]);
        }

        [$return] = DeliveryReturns::record($delivery, [
            'return_date' => $data['return_date'],
            'reason' => $data['reason'],
            'note' => $data['note'] ?? null,
            'client_uuid' => $data['client_uuid'],
            'lines' => array_map(fn (array $l) => ['delivery_line_id' => (int) $l['delivery_line_id'], 'quantity' => $l['quantity']], array_values($data['lines'])),
        ], $request->user());

        Inertia::flash('result', [
            'return' => ['id' => $return->id, 'number' => $return->number],
            'message' => Copy::fill(__('deliveries.return_saved'), ['nomor' => $return->number]),
            'create_href' => route('projects.deliveries.create', $delivery->project_id, false),
        ]);

        return redirect()->route('projects.deliveries', $delivery->project_id, 303);
    }
}
