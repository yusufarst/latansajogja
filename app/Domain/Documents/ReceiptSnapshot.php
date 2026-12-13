<?php

namespace App\Domain\Documents;

use App\Domain\Billing\InvoiceBalances;
use App\Domain\Billing\PaymentReceipts;
use App\Domain\Money\Terbilang;
use App\Models\Company;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Project;

/**
 * KW — Kuitansi (docs/09-DOCUMENTS.md §4.6), built from its final invoice: the payer (the client, or the treasurer
 * F-06), the amount in figures and words (the invoice total), the purpose (P-02 and the invoice number) and the optional
 * *Setuju dibayar* (F-05) and *Lunas dibayar* (F-06) columns. A Kuitansi is paperwork and never records money (BR-75):
 * finalized before its invoice is *Lunas* it prints *Untuk proses pembayaran* and leaves *Lunas dibayar* blank. It does
 * the same once the invoice has a final Kuitansi Pembayaran (KWP): the receipts of the payments carry the money, so this
 * invoice-level paperwork never reads as a second receipt of the full value (JOGJA-GAP-021).
 */
final class ReceiptSnapshot implements SnapshotBuilder
{
    /** Above this amount the receipt carries a meterai box (docs/09 §4.6). */
    public const STAMP_ABOVE = 5_000_000;

    public const PAYERS = ['client' => 'Klien', 'treasurer' => 'Bendahara'];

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
        $treasurer = InvoiceParts::official($facts['treasurer']);
        $payer = self::payer($project, $treasurer, $fields);
        $reference = InvoiceParts::invoiceReference($invoice);
        $paid = $invoice->status === 'final' && ($row = InvoiceBalances::row($invoice->id)) !== null && in_array($row->payment_status, ['paid', 'overpaid'], true);
        $receipts = $invoice->status === 'final' && PaymentReceipts::hasFinalReceipt($invoice->id);

        $source = [
            'company' => QuotationSnapshot::company($company),
            'payer' => $payer,
            'party' => InvoiceParts::party($project),
            'project' => [...InvoiceParts::project($project), 'account_code' => $facts['account_code']],
            'invoice' => ['id' => $invoice->id, 'number' => $reference['number'] ?? null, 'date_text' => $reference['date_text'] ?? null, 'total' => (int) $invoice->total],
            'approver' => InvoiceParts::official($facts['ppk']),
            'treasurer' => $treasurer,
        ];
        $total = (int) $invoice->total;

        return [
            'meta' => InvoiceParts::meta($document, $company, $date),
            'company' => InvoiceParts::company($document, $company),
            'payer' => $payer,
            'party' => $source['party'],
            'project' => $source['project'],
            'invoice' => $source['invoice'],
            'amount' => ['total' => $total, 'terbilang' => Terbilang::rupiah($total), 'stamp' => $total > self::STAMP_ABOVE],
            'approver' => $source['approver'],
            'treasurer' => $source['treasurer'],
            'options' => [
                'notes' => QuotationSnapshot::blank($fields['notes'] ?? null),
                // BR-75: a receipt finalized before the invoice is settled is for the client's payment process only; so is
                // one beside the receipts of the payments (KWP), which would otherwise repeat the whole value.
                'pre_payment' => ! $paid || $receipts,
                'receipts' => $receipts,
                'pre_payment_text' => __('billing.pre_payment_line'),
                'images' => false,
            ],
            'source' => ['type' => 'invoice', 'id' => $invoice->id, 'hash' => CanonicalJson::hash($source)],
        ];
    }

    public function readiness(Document $document, array $snapshot): Readiness
    {
        $r = new Readiness;
        InvoiceParts::requireCompany($r, $snapshot['company']);
        $invoice = Invoice::query()->find($document->source_id);
        $r->require('invoice', __('billing.readiness_invoice'), $invoice?->status === 'final' && $snapshot['invoice']['number'] !== null, 'invoice');
        $r->require('payer', __('billing.readiness_payer'), ($snapshot['payer']['name'] ?? null) !== null, 'payer');
        InvoiceParts::requireDateAndSignatory($r, $snapshot);
        $receipts = (bool) ($snapshot['options']['receipts'] ?? false);
        $r->warn('pre_payment', 'Invoice belum Lunas: Kuitansi dicetak dengan tulisan "Untuk proses pembayaran".', $snapshot['options']['pre_payment'] && ! $receipts);
        $r->warn('receipts', __('billing.kuitansi_receipts_warning'), $receipts);

        return $r;
    }

    /**
     * Who pays (docs/09 §4.6): the client, or the treasurer F-06 when the draft says so. The Kuitansi and the Kuitansi
     * Pembayaran read it the same way.
     *
     * @param  array<string, mixed>|null  $treasurer  {@see InvoiceParts::official()} of F-06
     * @param  array<string, mixed>  $fields  the document's own fields
     * @return array{kind: string, name: string|null, nip: string|null, position: string|null}
     */
    public static function payer(Project $project, ?array $treasurer, array $fields): array
    {
        return ($fields['payer'] ?? 'client') === 'treasurer'
            ? ['kind' => 'treasurer', 'name' => $treasurer['name'] ?? null, 'nip' => $treasurer['nip'] ?? null, 'position' => $treasurer['position'] ?? null]
            : ['kind' => 'client', 'name' => $project->client->name, 'nip' => null, 'position' => null];
    }

    public function sourceMissing(Document $document): ?string
    {
        $invoice = Invoice::query()->find($document->source_id);

        return $invoice === null || $invoice->status !== 'final' ? __('billing.invoice_not_final') : null;
    }
}
