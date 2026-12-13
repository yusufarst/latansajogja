<?php

namespace App\Domain\Billing;

use App\Domain\Documents\CanonicalJson;
use App\Domain\Documents\DocumentPdf;
use App\Domain\Documents\ReceiptAnnexSnapshot;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Project;
use App\Models\User;
use App\Support\Activity;
use App\Support\Copy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * What finalizing an invoice document does beyond the document engine (A-DOC-06, BR-62, BR-65), inside its transaction:
 * the invoice becomes final with its lines and totals frozen; a revision replaces them (never below what is already
 * settled) and gives its dependent documents revision drafts; a Kuitansi finalizes its Lampiran under the same number.
 * Nothing here records money (BR-75).
 */
final class InvoiceFinalizer
{
    /**
     * The strict plan of the invoice of an INV or NOTA document, checked before a number is drawn: the same rules as
     * creating it (kind, deliveries, cap of BR-61) and, for a revision, the new total against the settled amount.
     */
    public static function guard(Document $document): InvoicePlan
    {
        /** @var Invoice $invoice */
        $invoice = Invoice::query()->findOrFail($document->source_id);
        /** @var Project $project */
        $project = Project::query()->findOrFail($document->project_id);
        $plan = InvoiceBuilder::plan($project, self::input($invoice), $document->document_date->toDateString(), $invoice, true);
        InvoiceWriter::assertCap($project, $plan, $invoice->id);
        if ($document->revision > 0) {
            $settled = InvoiceBalances::settled($invoice);
            if ($plan->total() < $settled) {
                throw ValidationException::withMessages(['document' => Copy::fill(__('billing.revise_below_settled'), [
                    'baru' => BillingFigures::plain($plan->total()),
                    'selesai' => BillingFigures::plain($settled),
                ])]);
            }
            // JOGJA-GAP-003: a down payment never falls below what the Per pengiriman invoices already deduct from it. The
            // project value cannot fall below what is invoiced either (A-PRJ-05), so this is a second line of defence.
            $deducted = -(int) DB::table('invoice_lines as l')->join('invoices as i', 'i.id', '=', 'l.invoice_id')
                ->where('l.applies_invoice_id', $invoice->id)->where('i.status', '<>', 'void')->sum('l.amount');
            if ($deducted > 0 && BillingFigures::share($plan->total(), $plan->totals->ppn, $project->tax_mode) < $deducted) {
                throw ValidationException::withMessages(['document' => Copy::fill(__('billing.revise_below_deducted'), [
                    'dipotong' => BillingFigures::plain($deducted),
                ])]);
            }
        }

        return $plan;
    }

    /** The inputs of an invoice, as a plan reads them: kind, termin and the delivery scope. @return array<string, mixed> */
    public static function input(Invoice $invoice): array
    {
        return [
            'kind' => $invoice->kind,
            'termin_percent' => $invoice->termin_percent,
            'termin_amount' => $invoice->termin_amount,
            'delivery_ids' => $invoice->deliveries()->pluck('deliveries.id')->map(fn ($id) => (int) $id)->all(),
        ];
    }

    /** Freezes the invoice with the plan the document was finalized from; a revision replaces its figures (BR-62, BR-65). */
    public static function apply(Document $document, InvoicePlan $plan, User $user): void
    {
        /** @var Invoice $invoice */
        $invoice = Invoice::query()->whereKey($document->source_id)->lockForUpdate()->firstOrFail();
        if ($document->revision === 0) {
            // Lines are written while the invoice is still a draft; the status change then freezes them.
            InvoiceWriter::saveScope($invoice, $plan);
            $invoice->forceFill([...$plan->attributes(), 'status' => 'final', 'updated_by' => $user->id])->save();
        } else {
            // Only a revision being finalized may replace the frozen figures (the trigger reads this setting).
            DB::select("select set_config('app.invoice_revision', ?, true)", [(string) $invoice->id]);
            InvoiceLine::query()->where('invoice_id', $invoice->id)->delete();
            foreach ($plan->lines as $position => $line) {
                InvoiceLine::query()->insert([
                    'invoice_id' => $invoice->id,
                    'position' => $position + 1,
                    'project_item_id' => $line['project_item_id'],
                    'description' => $line['description'],
                    'quantity' => $line['quantity'],
                    'unit' => $line['unit'],
                    'unit_price' => $line['unit_price'],
                    'applies_invoice_id' => $line['applies_invoice_id'] ?? null,
                ]);
            }
            $before = $invoice->total;
            $invoice->forceFill([...$plan->attributes(), 'updated_by' => $user->id])->save();
            Activity::log('A-DOC-06', $invoice, ['total' => [$before, $plan->total()]],
                companyId: $invoice->company_id, projectId: $invoice->project_id, userId: $user->id);
            InvoiceDocuments::cascadeRevision($invoice, $document, $user);
        }
    }

    /**
     * A Kuitansi finalizes its Lampiran in the same action (docs/09 §4.7): the Lampiran takes the Kuitansi's number,
     * date and signatory, draws no number of its own and has no register entry. Returns the stored file path, so the
     * caller can delete it when the transaction fails.
     */
    public static function finalizeAnnex(Document $kuitansi, DocumentPdf $pdf, User $user): ?string
    {
        $annex = InvoiceDocuments::annexDraftOf($kuitansi);
        if ($annex === null) {
            return null;
        }
        $annex->forceFill([
            'number' => $kuitansi->number,
            'sequence' => $kuitansi->sequence,
            'issue_year' => $kuitansi->issue_year,
            'document_date' => $kuitansi->document_date->toDateString(),
            'signatory_id' => $kuitansi->signatory_id,
        ]);
        $snapshot = (new ReceiptAnnexSnapshot)->build($annex);
        $snapshot['meta'] = [
            ...$snapshot['meta'],
            'finalized_by' => $user->name,
            'finalized_at' => now()->toIso8601String(),
        ];
        $hash = CanonicalJson::hash($snapshot);
        $rendered = $pdf->final($annex, $snapshot);
        $path = DocumentPdf::finalPath($annex, $rendered->sha256);
        $disk = Storage::disk('local');
        $temporary = $path.'.part';
        try {
            $disk->put($temporary, $rendered->bytes);
            $disk->move($temporary, $path);
            Document::query()->where('lineage_id', $annex->lineage_id)->where('status', 'final')
                ->get()->each(fn (Document $previous) => $previous->forceFill(['status' => 'revised'])->save());
            $annex->forceFill([
                'status' => 'final',
                'template_version' => $snapshot['meta']['template_version'],
                'snapshot' => [...$snapshot, 'render' => ['pdf_sha256' => $rendered->sha256, 'page_count' => $rendered->pages]],
                'snapshot_hash' => $hash,
                'source_hash' => $snapshot['source']['hash'],
                'pdf_sha256' => $rendered->sha256,
                'pdf_path' => $path,
                'page_count' => $rendered->pages,
                'finalized_at' => now(),
                'finalized_by' => $user->id,
                'finalize_uuid' => (string) Str::uuid(),
            ])->save();
            Activity::log('A-DOC-06', $annex, ['status' => ['draft', 'final'], 'number' => [null, $annex->printedNumber()]],
                companyId: $annex->company_id, projectId: $annex->project_id, userId: $user->id);
        } catch (Throwable $e) {
            $disk->delete($temporary);
            $disk->delete($path);

            throw $e;
        }

        return $path;
    }
}
