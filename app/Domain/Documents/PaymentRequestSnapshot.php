<?php

namespace App\Domain\Documents;

use App\Domain\Billing\InvoiceBalances;
use App\Domain\Money\Terbilang;
use App\Models\Company;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Project;

/**
 * SPP — Surat Permintaan Pembayaran (docs/09-DOCUMENTS.md §4.8), built from its final invoice: addressed to the PPK
 * (F-05) or the head of the client (K-01), with the invoice number and date, the funding facts (F-02, F-03, F-04), the
 * client order (P-07), the bank block (I-08) and the unpaid balance as it was when the letter was drafted, in figures
 * and words. It asks for money; it never records any (BR-75).
 */
final class PaymentRequestSnapshot implements SnapshotBuilder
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
        $facts = ProjectFacts::of($project);
        $reference = InvoiceParts::invoiceReference($invoice);
        $amount = max(0, (int) ($fields['amount'] ?? 0));

        $source = [
            'company' => QuotationSnapshot::company($company),
            'party' => InvoiceParts::party($project),
            'project' => InvoiceParts::project($project),
            'addressee' => InvoiceParts::official($facts['ppk']),
            'funding' => ['source' => $facts['funding_source'], 'fiscal_year' => $facts['fiscal_year'], 'account_code' => $facts['account_code']],
            'invoice' => [
                'id' => $invoice->id,
                'number' => $reference['number'] ?? null,
                'date_text' => $reference['date_text'] ?? null,
                'label' => $invoice->label(),
                'total' => (int) $invoice->total,
            ],
            'bank' => InvoiceParts::bank($invoice),
        ];

        return [
            'meta' => InvoiceParts::meta($document, $company, $date),
            'company' => InvoiceParts::company($document, $company),
            'party' => $source['party'],
            'project' => $source['project'],
            'addressee' => $source['addressee'],
            'funding' => $source['funding'],
            'invoice' => $source['invoice'],
            'amount' => ['total' => $amount, 'terbilang' => Terbilang::rupiah($amount)],
            'bank' => $source['bank'],
            'options' => ['notes' => QuotationSnapshot::blank($fields['notes'] ?? null), 'images' => false],
            'source' => ['type' => 'invoice', 'id' => $invoice->id, 'hash' => CanonicalJson::hash($source)],
        ];
    }

    public function readiness(Document $document, array $snapshot): Readiness
    {
        $r = new Readiness;
        InvoiceParts::requireCompany($r, $snapshot['company']);
        $invoice = Invoice::query()->find($document->source_id);
        $r->require('invoice', __('billing.readiness_invoice'), $invoice?->status === 'final' && $snapshot['invoice']['number'] !== null, 'invoice');
        $unpaid = $invoice !== null && $invoice->status === 'final' && InvoiceBalances::remaining($invoice) > 0 && $snapshot['amount']['total'] > 0;
        $r->require('balance', __('billing.readiness_balance'), $unpaid, 'invoice');
        $r->require('bank', __('billing.readiness_bank'), $snapshot['bank'] !== null, 'bank');
        InvoiceParts::requireDateAndSignatory($r, $snapshot);

        return $r;
    }

    public function sourceMissing(Document $document): ?string
    {
        $invoice = Invoice::query()->find($document->source_id);

        return $invoice === null || $invoice->status !== 'final' ? __('billing.invoice_not_final') : null;
    }
}
