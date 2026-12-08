<?php

namespace App\Http\Controllers;

use App\Domain\Deliveries\DeliveryWriter;
use App\Models\Project;
use App\Support\BusinessDate;
use App\Support\Copy;
use Brick\Math\BigDecimal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** A-DLV-07 *Catat serah terima*: a service handover, recorded as *Diterima* at once, with an optional photo (BR-52). */
class HandoverController extends Controller
{
    public function store(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'recipient_name' => ['required', 'string', 'max:200', 'not_regex:/^\s*$/'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'client_uuid' => ['required', 'uuid'],
            'photo' => ['nullable', 'file'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.project_item_id' => ['required', 'integer', 'distinct'],
            'lines.*.quantity' => ['required', 'string', 'regex:/^\d{1,11}(\.\d{1,3})?$/'],
        ], [
            'lines.required' => __('deliveries.no_lines'),
            'lines.*.quantity.regex' => __('projects.quantity_format'),
            'recipient_name.*' => __('deliveries.recipient_required'),
        ]);
        if (BusinessDate::isFuture($data['date'])) {
            throw ValidationException::withMessages(['date' => __('deliveries.future_date')]);
        }
        $lines = [];
        foreach ($data['lines'] as $line) {
            if (! BigDecimal::of($line['quantity'])->isZero()) {
                $lines[] = ['project_item_id' => (int) $line['project_item_id'], 'quantity' => $line['quantity']];
            }
        }
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => __('deliveries.no_lines')]);
        }
        $notes = isset($data['notes']) ? trim($data['notes']) : '';

        DeliveryWriter::createHandover($project, [
            'date' => $data['date'],
            'recipient_name' => trim($data['recipient_name']),
            'notes' => $notes === '' ? null : $notes,
            'client_uuid' => $data['client_uuid'],
            'lines' => $lines,
        ], $request->file('photo'), $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-DLV-07', 'success')]);

        return redirect()->route('projects.deliveries', $project, 303);
    }
}
