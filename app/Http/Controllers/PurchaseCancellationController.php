<?php

namespace App\Http\Controllers;

use App\Domain\Documents\DocumentDrafts;
use App\Models\Document;
use App\Models\Project;
use App\Models\Purchase;
use App\Support\Activity;
use App\Support\Copy;
use App\Support\Tx;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * A-PUR-07 *Batalkan pembelian* (BR-80): only while nothing is received and no supplier payment is active. The
 * purchase becomes *Batal* with its reason, its final PO is voided with the same reason (the number is retired), an
 * open PO draft is deleted, and the purchase leaves the project costs.
 */
class PurchaseCancellationController extends Controller
{
    public function __invoke(Request $request, Purchase $purchase): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'between:10,500']], ['reason.*' => __('documents.reason_length')]);
        $reason = trim($data['reason']);
        if (mb_strlen($reason) < 10) {
            throw ValidationException::withMessages(['reason' => __('documents.reason_length')]);
        }
        $user = $request->user();

        Tx::run(function () use ($purchase, $reason, $user): void {
            if ($purchase->project_id !== null) {
                Project::query()->whereKey($purchase->project_id)->lock('for no key update')->first();
            }
            /** @var Purchase $locked */
            $locked = Purchase::query()->whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'cancelled') {
                throw ValidationException::withMessages(['reason' => __('purchases.cancelled')]);
            }
            if (! PurchaseController::cancellable($locked)) {
                throw ValidationException::withMessages(['reason' => Copy::action('A-PUR-07', 'disabled_reason')]);
            }

            $documents = Document::query()->where('source_type', 'purchase')->where('source_id', $locked->id)
                ->whereIn('status', ['draft', 'final'])->orderBy('id')->lockForUpdate()->get();
            $voided = null;
            foreach ($documents->where('status', 'final') as $final) {
                $voided = DocumentDrafts::voidLocked($final, $reason, $user)->printedNumber();
            }
            // A first draft that was never finalized has no number to retire.
            Document::query()->where('source_type', 'purchase')->where('source_id', $locked->id)->where('status', 'draft')->delete();

            $from = $locked->status;
            $locked->forceFill(['status' => 'cancelled', 'cancel_reason' => $reason, 'cancelled_at' => now(), 'cancelled_by' => $user->id])->save();
            Activity::log('A-PUR-07', $locked, array_filter([
                'status' => [$from, 'cancelled'],
                'po' => $voided !== null ? [$voided, null] : null,
            ]), reason: $reason, companyId: $locked->company_id, projectId: $locked->project_id, userId: $user->id);
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-PUR-07', 'success')]);

        return redirect()->route('purchases.show', $purchase, 303);
    }
}
