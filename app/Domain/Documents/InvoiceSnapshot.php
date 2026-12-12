<?php

namespace App\Domain\Documents;

use App\Domain\Billing\BillingFigures;
use App\Domain\Billing\InvoiceBalances;
use App\Domain\Billing\InvoiceBuilder;
use App\Domain\Billing\InvoiceFinalizer;
use App\Domain\Money\Terbilang;
use App\Enums\ProjectStatus;
use App\Models\Company;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Project;
use App\Support\Copy;

/**
 * INV and NOTA — the two layouts of one invoice (docs/09-DOCUMENTS.md §4.5), built from the invoice record, the project
 * and the company's tax settings effective on the document date (BR-22). A draft computes its lines live; finalizing
 * freezes them (BR-62). It is a commercial invoice, never a tax invoice: no Faktur Pajak number or wording (BR-24).
 */
final class InvoiceSnapshot implements SnapshotBuilder
{
    public function build(Document $document): array
    {
        /** @var Invoice $invoice */
        $invoice = Invoice::query()->findOrFail($document->source_id);
        /** @var Project $project */
        $project = Project::query()->findOrFail($document->project_id);
        /** @var Company $company */
        $company = Company::query()->findOrFail($document->company_id);
        $date = $document->document_date->toDateString();
        $fields = $document->fields ?? [];
        $plan = InvoiceBuilder::plan($project, InvoiceFinalizer::input($invoice), $date, $invoice, false);
        $tax = $company->taxOn($date);

        $lines = array_values(array_map(fn (array $line, int $i) => [
            'no' => $i + 1,
            'name' => $line['description'],
            'specification' => $line['specification'],
            'quantity' => $line['quantity'],
            'unit' => $line['unit'],
            'unit_price' => $line['unit_price'],
            'amount' => $line['amount'],
        ], $plan->lines, array_keys($plan->lines)));
        $label = $plan->kind === 'termin' ? 'Termin '.$plan->terminNo : (Invoice::KIND_LABELS[$plan->kind] ?? $plan->kind);

        $source = [
            'company' => QuotationSnapshot::company($company),
            'party' => InvoiceParts::party($project),
            'project' => InvoiceParts::project($project),
            'invoice' => [
                'id' => $invoice->id,
                'kind' => $plan->kind,
                'label' => $label,
                'layout' => $invoice->layout,
                'termin_no' => $plan->terminNo,
                'termin_percent' => $plan->terminPercent === null ? null : InvoiceBuilder::percentText($plan->terminPercent),
                'termin_amount' => $plan->terminAmount,
            ],
            'lines' => $lines,
            'totals' => [...$plan->totals->toArray(), 'terbilang' => Terbilang::rupiah($plan->totals->total)],
            'tax' => [...$tax->toArray(), 'mode' => $plan->taxMode->value, 'effective_from' => $company->taxSettingOn($date)?->effective_from?->toDateString()],
            'bank' => InvoiceParts::bank($invoice),
            'terms' => QuotationSnapshot::blank($company->payment_terms_text),
            'due_days' => (int) $company->due_days,
        ];

        return [
            'meta' => InvoiceParts::meta($document, $company, $date),
            'company' => InvoiceParts::company($document, $company),
            'party' => $source['party'],
            'project' => $source['project'],
            // Outside the source hash: a warning of this build, never a fact that makes a final document drift.
            'invoice' => [...$source['invoice'], 'mixed_tax' => $plan->mixedTax],
            'lines' => $lines,
            'totals' => $source['totals'],
            'tax' => $source['tax'],
            'bank' => $source['bank'],
            'options' => [
                'notes' => QuotationSnapshot::blank($fields['notes'] ?? null),
                'terms' => $source['terms'],
                'due_days' => $source['due_days'],
                'images' => false,
            ],
            'source' => ['type' => 'invoice', 'id' => $invoice->id, 'hash' => CanonicalJson::hash($source)],
        ];
    }

    public function readiness(Document $document, array $snapshot): Readiness
    {
        $r = new Readiness;
        InvoiceParts::requireCompany($r, $snapshot['company']);
        $invoice = $snapshot['meta']['type'] === 'INV';
        if ($invoice) {
            $r->require('client', __('billing.readiness_client_address'), $snapshot['party']['address'] !== null, 'client');
            $r->require('bank', __('billing.readiness_bank'), $snapshot['bank'] !== null, 'bank');
        }
        $count = count($snapshot['lines']);
        $r->require('lines', $count > 0 ? __('billing.readiness_lines').': '.$count.' baris' : __('billing.readiness_lines'), $count > 0, 'lines');
        $r->require('total', __('billing.readiness_total'), $snapshot['totals']['total'] > 0, 'total');
        if ($document->revision === 0) {
            $running = Project::query()->whereKey($document->project_id)->where('status', ProjectStatus::Active->value)->exists();
            $r->require('project', __('billing.readiness_project_running'), $running, 'project');
        } else {
            // BR-65: a revision may not go below what is settled; the checklist says so before *Finalkan* is tried.
            $settled = InvoiceBalances::settled(Invoice::query()->findOrFail($document->source_id));
            $r->require('settled', Copy::fill(__('billing.revise_below_settled'), [
                'baru' => BillingFigures::plain($snapshot['totals']['total']),
                'selesai' => BillingFigures::plain($settled),
            ]), $snapshot['totals']['total'] >= $settled, 'total');
        }
        InvoiceParts::requireDateAndSignatory($r, $snapshot);
        $r->warn('npwp', 'NPWP perusahaan kosong padahal perusahaan PKP', $snapshot['tax']['is_pkp'] && $snapshot['company']['npwp'] === null);
        $r->warn('tax_version', __('billing.warn_mixed_tax'), (bool) ($snapshot['invoice']['mixed_tax'] ?? false));

        return $r;
    }

    public function sourceMissing(Document $document): ?string
    {
        $invoice = Invoice::query()->find($document->source_id);
        if ($invoice === null || $invoice->status === 'void') {
            return __('billing.invoice_missing');
        }
        if ($document->revision === 0 && $invoice->status !== 'draft') {
            return __('billing.not_draft');
        }
        if ($document->revision > 0 && $invoice->status !== 'final') {
            return __('billing.not_final');
        }

        return null;
    }
}
