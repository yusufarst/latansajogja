<?php

namespace App\Http\Controllers\Stock;

use App\Domain\Stock\Issuing;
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
 * A-STK-02 *Batalkan penerimaan* / *Batalkan pengeluaran* (BR-104, BR-105). The record becomes *Dibatalkan* with its
 * reason and keeps its number. A receipt removes its quantities as decreases at the current average; an issue puts
 * back exactly the quantities and values it removed. A count is never cancelled after posting (BR-106): 404.
 */
class RecordCancellationController extends Controller
{
    public function __invoke(Request $request, StockRecord $record): RedirectResponse
    {
        abort_unless(in_array($record->type, ['receipt', 'issue'], true), 404);
        $data = $request->validate(['reason' => ['required', 'string', 'between:10,500']], ['reason.*' => __('documents.reason_length')]);
        $reason = trim($data['reason']);
        if (mb_strlen($reason) < 10) {
            throw ValidationException::withMessages(['reason' => __('documents.reason_length')]);
        }
        $user = $request->user();

        Tx::run(fn () => $record->type === 'receipt'
            ? Receiving::cancel($record, $reason, $user)
            : Issuing::cancel($record, $reason, $user));
        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-STK-02', 'success', [
            'Penerimaan atau Pengeluaran' => $record->type === 'receipt' ? 'Penerimaan' : 'Pengeluaran',
            'nomor' => $record->number,
        ])]);

        return redirect()->route('stock.records.show', $record, 303);
    }
}
