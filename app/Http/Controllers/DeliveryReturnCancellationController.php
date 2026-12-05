<?php

namespace App\Http\Controllers;

use App\Domain\Deliveries\DeliveryReturns;
use App\Models\DeliveryReturn;
use App\Support\Copy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** A-DLV-09 *Batalkan retur* (BR-54, BR-51, BR-103): see {@see DeliveryReturns::cancel()}. */
class DeliveryReturnCancellationController extends Controller
{
    public function __invoke(Request $request, DeliveryReturn $return): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'between:10,500']], ['reason.*' => __('documents.reason_length')]);
        $reason = trim($data['reason']);
        if (mb_strlen($reason) < 10) {
            throw ValidationException::withMessages(['reason' => __('documents.reason_length')]);
        }
        DeliveryReturns::cancel($return, $reason, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-DLV-09', 'success', ['nomor' => $return->number])]);

        return redirect()->route('projects.deliveries', $return->project_id, 303);
    }
}
