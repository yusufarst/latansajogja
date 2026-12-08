<?php

namespace App\Http\Controllers;

use App\Domain\Deliveries\DeliveryCancellation;
use App\Models\Delivery;
use App\Support\Copy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** A-DLV-06 *Batalkan pengiriman / serah terima* (BR-52, BR-53): see {@see DeliveryCancellation}. */
class DeliveryCancellationController extends Controller
{
    public function __invoke(Request $request, Delivery $delivery): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'between:10,500']], ['reason.*' => __('documents.reason_length')]);
        $reason = trim($data['reason']);
        if (mb_strlen($reason) < 10) {
            throw ValidationException::withMessages(['reason' => __('documents.reason_length')]);
        }
        $kind = $delivery->kind === 'goods' ? 'Pengiriman' : 'Serah terima';
        DeliveryCancellation::run($delivery, $reason, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-DLV-06', 'success', ['Pengiriman atau Serah terima' => $kind])]);

        return redirect()->route('projects.deliveries', $delivery->project_id, 303);
    }
}
