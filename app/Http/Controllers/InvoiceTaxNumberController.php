<?php

namespace App\Http\Controllers;

use App\Domain\Billing\TaxEvidence;
use App\Models\Invoice;
use App\Support\Activity;
use App\Support\Copy;
use App\Support\Tx;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * A-INV-07 *Simpan nomor faktur pajak* (JOGJA-GAP-007): records, changes or clears the NSFP of the Faktur Pajak the user
 * made outside this app for a final invoice with PPN (BR-24: the app never generates one). Digits only, 16 or 17 (dots,
 * dashes and spaces are dropped), unique per company among invoices that are not void.
 */
class InvoiceTaxNumberController extends Controller
{
    public function __invoke(Request $request, Invoice $invoice): RedirectResponse
    {
        $data = $request->validate([
            'tax_invoice_number' => ['nullable', 'string', 'max:40'],
            'file' => ['nullable', 'file', 'max:10240'],
            'replace_tax' => ['nullable', 'boolean'],
        ]);
        $digits = preg_replace('/[\s.\-]/', '', (string) ($data['tax_invoice_number'] ?? ''));
        if ($digits !== '' && preg_match('/^\d{16,17}$/', $digits) !== 1) {
            throw ValidationException::withMessages(['tax_invoice_number' => __('billing.tax_invoice_format')]);
        }
        $number = $digits === '' ? null : $digits;
        if ($request->hasFile('file')) {
            TaxEvidence::attach($invoice->project, $invoice->id, $request->user(), $request->file('file'), $number, $request->boolean('replace_tax'));
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Berkas dan nomor faktur tersimpan pada tagihan.']);

            return back(303);
        }

        try {
            $saved = Tx::run(function () use ($invoice, $number, $request): Invoice {
                /** @var Invoice $locked */
                $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
                if ($locked->status !== 'final' || (int) $locked->ppn <= 0) {
                    throw ValidationException::withMessages(['tax_invoice_number' => Copy::action('A-INV-07', 'disabled_reason')]);
                }
                if ($number !== null && Invoice::query()->where('company_id', $locked->company_id)->where('status', '<>', 'void')
                    ->where('tax_invoice_number', $number)->whereKeyNot($locked->id)->exists()) {
                    throw ValidationException::withMessages(['tax_invoice_number' => __('billing.tax_invoice_taken')]);
                }
                $before = $locked->tax_invoice_number;
                if ($before !== $number && DB::table('invoice_tax_files')->where('invoice_id', $locked->id)->exists()) {
                    throw ValidationException::withMessages(['tax_invoice_number' => 'Nomor mengikuti berkas terhubung. Unggah penggantinya untuk mengubah nomor.']);
                }
                if ($before !== $number) {
                    $locked->forceFill(['tax_invoice_number' => $number, 'updated_by' => $request->user()->id])->save();
                    Activity::log('A-INV-07', $locked, ['tax_invoice_number' => [$before, $number]],
                        companyId: $locked->company_id, projectId: $locked->project_id, userId: $request->user()->id);
                }

                return $locked;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['tax_invoice_number' => __('billing.tax_invoice_taken')]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-INV-07', 'success')]);

        return $request->boolean('from_list') ? redirect()->back(303) : redirect()->route('projects.billing', $saved->project_id, 303);
    }
}
