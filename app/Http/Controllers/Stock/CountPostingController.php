<?php

namespace App\Http\Controllers\Stock;

use App\Domain\Stock\Counting;
use App\Http\Controllers\Controller;
use App\Models\StockRecord;
use App\Support\Copy;
use App\Support\Tx;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * A-STK-06 *Posting penyesuaian* (BR-106): needs `inventory.manage`, and `inventory.adjust` when a counted line differs.
 * The `version` is the one *Tinjau selisih* showed; a count that changed since is refused (409 STALE_VERSION).
 */
class CountPostingController extends Controller
{
    public function __invoke(Request $request, StockRecord $record): RedirectResponse
    {
        abort_unless($record->type === 'count', 404);
        $data = $request->validate(['version' => ['required', 'integer', 'min:1']]);
        $user = $request->user();

        $outcome = Tx::run(fn () => Counting::post($record, (int) $data['version'], $user));
        $posted = $outcome['record'];
        Inertia::flash('countResult', [
            'record' => ['id' => $posted->id, 'number' => $posted->number],
            'message' => Copy::fill(__('stock.count_posted'), ['nomor' => $posted->number]),
        ]);

        return redirect()->route('stock.counts.index', ['company' => $posted->company_id], 303);
    }
}
