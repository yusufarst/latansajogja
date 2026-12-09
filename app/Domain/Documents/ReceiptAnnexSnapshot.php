<?php

namespace App\Domain\Documents;

use App\Domain\Money\DateInWords;
use App\Domain\Money\Terbilang;
use App\Models\Company;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Project;
use App\Models\ProjectItem;

/**
 * LKW — Lampiran Kuitansi (docs/09-DOCUMENTS.md §4.7): the invoice lines with prices and its totals, under the number
 * of its Kuitansi (no sequence of its own). It is read from the frozen invoice, so it follows the Kuitansi: revised,
 * finalized and voided with it, never alone.
 */
final class ReceiptAnnexSnapshot implements SnapshotBuilder
{
    public function build(Document $document): array
    {
        /** @var Document $kuitansi */
        $kuitansi = Document::query()->findOrFail($document->parent_document_id);
        /** @var Invoice $invoice */
        $invoice = Invoice::query()->findOrFail($kuitansi->source_id);
        /** @var Project $project */
        $project = Project::query()->findOrFail($document->project_id);
        /** @var Company $company */
        $company = Company::query()->findOrFail($document->company_id);
        $date = $kuitansi->document_date->toDateString();
        $specifications = ProjectItem::query()->where('project_id', $project->id)->pluck('specification', 'id');

        $lines = InvoiceLine::query()->where('invoice_id', $invoice->id)->orderBy('position')->orderBy('id')->get()
            ->values()->map(fn (InvoiceLine $line, int $i) => [
                'no' => $i + 1,
                'name' => $line->description,
                'specification' => QuotationSnapshot::blank($line->project_item_id === null ? null : ($specifications[$line->project_item_id] ?? null)),
                'quantity' => (string) $line->quantity,
                'unit' => $line->unit,
                'unit_price' => (int) $line->unit_price,
                'amount' => (int) $line->amount,
            ])->all();
        $totals = [
            'subtotal' => (int) $invoice->subtotal,
            'dpp' => $invoice->dpp === null ? null : (int) $invoice->dpp,
            'ppn' => (int) $invoice->ppn,
            'total' => (int) $invoice->total,
            'shows_dpp' => false,
            'terbilang' => Terbilang::rupiah((int) $invoice->total),
        ];
        $reference = InvoiceParts::invoiceReference($invoice);
        $taxSetting = $company->taxOn($reference['date'] ?? $date);
        $totals['shows_dpp'] = $invoice->dpp !== null && $taxSetting->numerator !== $taxSetting->denominator;
        $source = [
            'company' => QuotationSnapshot::company($company),
            'project' => ['id' => $project->id, 'number' => $project->number, 'title' => $project->title],
            'kuitansi' => $kuitansi->number,
            'invoice' => ['id' => $invoice->id, 'number' => $reference['number'] ?? null],
            'lines' => $lines,
            'totals' => $totals,
            'tax' => ['is_pkp' => $invoice->ppn > 0, 'ppn_rate' => $taxSetting->rate, 'mode' => $invoice->tax_mode->value],
        ];

        $meta = InvoiceParts::meta($document, $company, $date);

        return [
            'meta' => [
                ...$meta,
                // The Lampiran is titled with the number of its Kuitansi and prints that number as its own.
                'number' => $kuitansi->number,
                'printed_number' => $kuitansi->printedNumber(),
                'sequence' => $kuitansi->sequence,
                'issue_year' => $kuitansi->issue_year,
                'revision' => $kuitansi->revision,
                'date_text' => DateInWords::long($date),
            ],
            'company' => InvoiceParts::company($document, $company),
            'project' => $source['project'],
            'invoice' => $source['invoice'],
            'lines' => $lines,
            'totals' => $totals,
            'tax' => $source['tax'],
            'options' => ['images' => false],
            'source' => ['type' => 'invoice', 'id' => $invoice->id, 'hash' => CanonicalJson::hash($source)],
        ];
    }

    public function readiness(Document $document, array $snapshot): Readiness
    {
        $r = new Readiness;
        InvoiceParts::requireCompany($r, $snapshot['company']);
        $r->require('kuitansi', 'Kuitansi', $document->parent_document_id !== null && ($snapshot['meta']['number'] ?? null) !== null, 'kuitansi');
        $r->require('lines', __('billing.readiness_lines'), count($snapshot['lines']) > 0, 'lines');
        InvoiceParts::requireDateAndSignatory($r, $snapshot);

        return $r;
    }

    public function sourceMissing(Document $document): ?string
    {
        return $document->parent_document_id === null ? __('billing.invoice_not_final') : null;
    }
}
