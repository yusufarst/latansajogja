<?php

namespace App\Domain\Documents;

use App\Domain\Billing\PaymentReceipts;
use App\Domain\Money\DateInWords;
use App\Domain\Money\Terbilang;
use App\Models\Company;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentDeduction;
use App\Models\Project;

/**
 * KWP — Kuitansi Pembayaran (docs/09-DOCUMENTS.md §4.6a, JOGJA-GAP-021), built from one confirmed payment of a final
 * invoice: the payer (the client, or the treasurer F-06), the cash that arrived in figures and words, the purpose (P-02,
 * the invoice number and the payment date), how it was paid and the deductions the client made, listed as information
 * only. The amount is the payment's `cash_amount`, never the invoice total and never a deduction. It is paperwork and
 * records nothing (BR-75): the payment already did.
 */
final class PaymentReceiptSnapshot implements SnapshotBuilder
{
    public function build(Document $document): array
    {
        /** @var Payment $payment */
        $payment = Payment::query()->with(['deductions', 'bankAccount'])->findOrFail($document->source_id);
        /** @var Invoice $invoice */
        $invoice = Invoice::query()->findOrFail($payment->invoice_id);
        /** @var Project $project */
        $project = Project::query()->findOrFail($document->project_id);
        /** @var Company $company */
        $company = Company::query()->findOrFail($document->company_id);
        $date = $document->document_date->toDateString();
        $fields = $document->fields ?? [];
        $facts = ProjectFacts::of($project);
        $payer = ReceiptSnapshot::payer($project, InvoiceParts::official($facts['treasurer']), $fields);
        $reference = InvoiceParts::invoiceReference($invoice);
        $cash = (int) $payment->cash_amount;
        $deductions = $payment->deductions->map(fn (PaymentDeduction $d) => [
            'type' => $d->type, 'label' => $d->label(), 'amount' => (int) $d->amount, 'reference' => $d->reference,
        ])->values()->all();
        $deductionTotal = array_sum(array_column($deductions, 'amount'));
        $received = $payment->received_date->toDateString();

        $source = [
            'company' => QuotationSnapshot::company($company),
            'payer' => $payer,
            'party' => InvoiceParts::party($project),
            'project' => [...InvoiceParts::project($project), 'account_code' => $facts['account_code']],
            'invoice' => ['id' => $invoice->id, 'number' => $reference['number'] ?? null, 'date_text' => $reference['date_text'] ?? null],
            'payment' => [
                'id' => $payment->id,
                'received_date' => $received,
                'date_text' => DateInWords::long($received),
                'method' => $payment->method,
                'method_label' => Payment::METHOD_LABELS[$payment->method] ?? $payment->method,
                'bank' => $payment->bankAccount === null ? null : trim($payment->bankAccount->bank_name.' '.$payment->bankAccount->account_number),
                'reference' => QuotationSnapshot::blank($payment->reference),
                'cash' => $cash,
                'deductions' => $deductions,
                'deductions_total' => $deductionTotal,
                'settled' => $cash + $deductionTotal,
            ],
        ];

        return [
            'meta' => InvoiceParts::meta($document, $company, $date),
            'company' => InvoiceParts::company($document, $company),
            'payer' => $payer,
            'party' => $source['party'],
            'project' => $source['project'],
            'invoice' => $source['invoice'],
            'payment' => $source['payment'],
            // The amount is the cash that arrived; the meterai box follows it (docs/09 §4.6).
            'amount' => ['total' => $cash, 'terbilang' => Terbilang::rupiah($cash), 'stamp' => $cash > ReceiptSnapshot::STAMP_ABOVE],
            'options' => [
                'notes' => QuotationSnapshot::blank($fields['notes'] ?? null),
                'images' => false,
            ],
            'source' => ['type' => 'payment', 'id' => $payment->id, 'hash' => CanonicalJson::hash($source)],
        ];
    }

    public function readiness(Document $document, array $snapshot): Readiness
    {
        $r = new Readiness;
        InvoiceParts::requireCompany($r, $snapshot['company']);
        $payment = Payment::query()->find($document->source_id);
        $invoice = $payment === null ? null : Invoice::query()->find($payment->invoice_id);
        $r->require('invoice', __('billing.readiness_invoice'), $invoice?->status === 'final' && $snapshot['invoice']['number'] !== null, 'invoice');
        $r->require('payment', __('billing.readiness_receipt_payment'), $payment !== null && $payment->status === 'active' && (int) $payment->cash_amount > 0, 'payment');
        $r->require('payer', __('billing.readiness_payer'), ($snapshot['payer']['name'] ?? null) !== null, 'payer');
        InvoiceParts::requireDateAndSignatory($r, $snapshot);

        return $r;
    }

    /** The reason a receipt cannot be drafted or finalized now, else null: see {@see PaymentReceipts::refusal()}. */
    public function sourceMissing(Document $document): ?string
    {
        $payment = Payment::query()->find($document->source_id);
        $invoice = $payment === null ? null : Invoice::query()->find($payment->invoice_id);

        return $payment === null || $invoice === null ? __('billing.payment_not_active') : PaymentReceipts::refusal($payment, $invoice);
    }
}
