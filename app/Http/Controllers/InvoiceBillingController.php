<?php

namespace App\Http\Controllers;

use App\Domain\Billing\InvoiceBilling;
use App\Models\Invoice;
use App\Support\Copy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** A-INV-04 *Tandai sudah ditagihkan* and A-INV-05 *Batalkan tanda ditagihkan* (BR-63); see {@see InvoiceBilling}. */
class InvoiceBillingController extends Controller
{
    public function store(Request $request, Invoice $invoice): RedirectResponse
    {
        $data = $request->validate([
            'billed_date' => ['nullable', 'date_format:Y-m-d'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $marked = InvoiceBilling::mark($invoice, $data['billed_date'] ?? null, $data['due_date'] ?? null, $request->user());
        Inertia::flash('toast', [
            'type' => 'success',
            'message' => Copy::action('A-INV-04', 'success', ['tanggal' => $marked->due_date?->format('d-m-Y') ?? '']),
        ]);

        return $this->back($request, $marked);
    }

    public function destroy(Request $request, Invoice $invoice): RedirectResponse
    {
        $unmarked = InvoiceBilling::unmark($invoice, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-INV-05', 'success')]);

        return $this->back($request, $unmarked);
    }

    /** The stage of the project, or the list the action started from. */
    private function back(Request $request, Invoice $invoice): RedirectResponse
    {
        return $request->boolean('from_list')
            ? redirect()->back(303)
            : redirect()->route('projects.billing', $invoice->project_id, 303);
    }
}
