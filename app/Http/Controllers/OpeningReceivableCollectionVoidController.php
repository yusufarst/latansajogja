<?php

namespace App\Http\Controllers;

use App\Domain\Billing\OpeningReceivableCollections;
use App\Domain\Billing\OpeningReceivables;
use App\Models\OpeningReceivableCollection;
use App\Support\Copy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** A-OAR-04 *Batalkan pelunasan piutang awal* (BR-78): the collection is voided with a reason and the status recomputed. */
class OpeningReceivableCollectionVoidController extends Controller
{
    public function __invoke(Request $request, OpeningReceivableCollection $openingCollection): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:500']], ['reason.*' => __('documents.reason_length')]);
        $voided = OpeningReceivableCollections::void($openingCollection, trim($data['reason']), $request->user());
        Inertia::flash('toast', [
            'type' => 'success',
            'message' => Copy::action('A-OAR-04', 'success', ['status' => OpeningReceivables::statusLabel($voided->opening_receivable_id)]),
        ]);

        return redirect()->route('opening-receivables.show', $voided->opening_receivable_id, 303);
    }
}
