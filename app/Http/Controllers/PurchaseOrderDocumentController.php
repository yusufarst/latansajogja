<?php

namespace App\Http\Controllers;

use App\Domain\Documents\DocumentDrafts;
use App\Models\Purchase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** A-PUR-11 *Buat PO*: the PO draft of a purchase, with or without a project; opens the editor (S-30). */
class PurchaseOrderDocumentController extends Controller
{
    public function __invoke(Request $request, Purchase $purchase): RedirectResponse
    {
        $data = $request->validate(['client_uuid' => ['required', 'uuid']]);
        if ($purchase->status === 'cancelled') {
            throw ValidationException::withMessages(['purchase' => __('purchases.cancelled')]);
        }
        [$document] = DocumentDrafts::createPurchaseOrder($purchase, $data['client_uuid'], $request->user());

        return redirect()->route('documents.show', $document, 303);
    }
}
