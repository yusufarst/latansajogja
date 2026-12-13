<?php

namespace App\Http\Controllers;

use App\Domain\Billing\OpeningReceivables;
use App\Models\OpeningReceivable;
use App\Support\Copy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** A-OAR-02 *Batalkan piutang awal* (BR-77): the record is voided with a reason, never deleted; refused while a collection stands. */
class OpeningReceivableVoidController extends Controller
{
    public function __invoke(Request $request, OpeningReceivable $openingReceivable): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:500']], ['reason.*' => __('documents.reason_length')]);
        OpeningReceivables::void($openingReceivable, trim($data['reason']), $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-OAR-02', 'success')]);

        return redirect()->route('opening-receivables.show', $openingReceivable, 303);
    }
}
