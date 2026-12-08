<?php

namespace App\Http\Controllers\Stock;

use App\Domain\Stock\Receiving;
use App\Http\Controllers\Controller;
use App\Models\StockRecord;
use App\Support\Copy;
use App\Support\Tx;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * A-STK-02 *Batalkan penerimaan* (BR-104). The record becomes *Dibatalkan* with its reason and keeps its number;
 * a receipt removes its quantities as decreases at the current average. Cancelling an issue arrives with S12.
 */
class RecordCancellationController extends Controller
{
    public function __invoke(Request $request, StockRecord $record): RedirectResponse
    {
        abort_unless($record->type === 'receipt', 404);
        $data = $request->validate(['reason' => ['required', 'string', 'between:10,500']], ['reason.*' => __('documents.reason_length')]);
        $reason = trim($data['reason']);
        if (mb_strlen($reason) < 10) {
            throw ValidationException::withMessages(['reason' => __('documents.reason_length')]);
        }
        $user = $request->user();

        Tx::run(fn () => Receiving::cancel($record, $reason, $user));
        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-STK-02', 'success', [
            'Penerimaan atau Pengeluaran' => 'Penerimaan',
            'nomor' => $record->number,
        ])]);

        return redirect()->route('stock.records.show', $record, 303);
    }
}
