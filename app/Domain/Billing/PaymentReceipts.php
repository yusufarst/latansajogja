<?php

namespace App\Domain\Billing;

use App\Domain\Documents\DocumentDrafts;
use App\Domain\Documents\DocumentType;
use App\Exceptions\IdempotencyMismatch;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Project;
use App\Models\User;
use App\Support\Activity;
use App\Support\BusinessDate;
use App\Support\Copy;
use App\Support\Tx;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The Kuitansi Pembayaran (KWP, docs/09 §4.6a; JOGJA-GAP-021): one receipt for one confirmed payment, for the cash that
 * arrived and linked to its invoice. It is paperwork like every document and never records money (BR-75): it is made on
 * demand from an active payment with cash (A-PAY-04), finalized, revised and voided like any document, and voided with
 * its payment (A-PAY-02) so a reversed payment leaves a *Batal* receipt that stays listed and whose number is never
 * reused. Every function runs inside the caller's transaction or opens its own under the project, invoice and payment
 * locks of docs/02 §9 (lock order 1, 5 and then the payment, before the document).
 */
final class PaymentReceipts
{
    public const TYPE = 'KWP';

    /** A-PAY-04: the open draft or the current final of this payment when there is one, else a new draft. Returns [document, created]. @return array{0: Document, 1: bool} */
    public static function create(Payment $payment, string $uuid, User $user): array
    {
        $first = Document::query()->where('client_uuid', $uuid)->first();
        if ($first !== null) {
            return self::isReceiptOf($first, $payment) ? [$first, false] : throw new IdempotencyMismatch;
        }

        try {
            return Tx::run(function () use ($payment, $uuid, $user): array {
                /** @var Project $project */
                $project = Project::query()->whereKey($payment->project_id)->lock('for no key update')->firstOrFail();
                if ($project->status->value === 'cancelled') {
                    throw ValidationException::withMessages(['payment' => __('projects.closed')]);
                }
                /** @var Invoice $invoice */
                $invoice = Invoice::query()->whereKey($payment->invoice_id)->lockForUpdate()->firstOrFail();
                /** @var Payment $locked */
                $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
                $existing = Document::query()->where('source_type', 'payment')->where('source_id', $locked->id)->where('type', self::TYPE)
                    ->whereIn('status', ['draft', 'final'])->orderByRaw("status = 'draft' desc")->orderByDesc('id')->first();
                if ($existing !== null) {
                    return [$existing, false];
                }
                if (($refusal = self::refusal($locked, $invoice)) !== null) {
                    throw ValidationException::withMessages(['payment' => $refusal]);
                }

                $kind = DocumentType::of(self::TYPE);
                $document = new Document([
                    'company_id' => $locked->company_id,
                    'project_id' => $locked->project_id,
                    'type' => self::TYPE,
                    'source_type' => 'payment',
                    'source_id' => $locked->id,
                    'lineage_id' => (string) Str::uuid(),
                    'revision' => 0,
                    'status' => 'draft',
                    'number_code' => $kind->numberCode,
                    'document_date' => BusinessDate::today(),
                    'signatory_id' => DocumentDrafts::defaultSignatory($locked->company_id, self::TYPE),
                    // The payer is the client unless the user picks the treasurer (F-06); the amount is the payment's cash.
                    'fields' => ['payer' => 'client', 'notes' => null],
                    'client_uuid' => $uuid,
                    'created_by' => $user->id,
                    'updated_by' => $user->id,
                ]);
                $document->save();
                Activity::log('A-PAY-04', $document, ['status' => [null, 'draft'], 'type' => [null, self::TYPE], 'cash' => [null, (int) $locked->cash_amount]],
                    companyId: $locked->company_id, projectId: $locked->project_id, userId: $user->id);

                return [$document, true];
            });
        } catch (UniqueConstraintViolationException) {
            $first = Document::query()->where('client_uuid', $uuid)->first();
            if ($first !== null) {
                return self::isReceiptOf($first, $payment) ? [$first, false] : throw new IdempotencyMismatch;
            }
            $open = Document::query()->where('source_type', 'payment')->where('source_id', $payment->id)->where('type', self::TYPE)
                ->where('status', 'draft')->where('revision', 0)->first();

            return $open !== null ? [$open, false] : throw new IdempotencyMismatch;
        }
    }

    /**
     * Why this payment cannot get a receipt, or null when it can: only an active payment with cash of a final invoice
     * (nothing is receipted for money that did not arrive), and never beside a final Kuitansi printed as settled, which
     * would make a second receipt of the whole value.
     */
    public static function refusal(Payment $payment, Invoice $invoice): ?string
    {
        if ($payment->status !== 'active') {
            return __('billing.payment_not_active');
        }
        if ($invoice->status !== 'final') {
            return __('billing.invoice_not_final');
        }
        if ((int) $payment->cash_amount <= 0) {
            return Copy::action('A-PAY-04', 'disabled_reason');
        }
        if (($settled = self::settledKuitansi($invoice->id)) !== null) {
            return __('billing.receipt_settled_kuitansi', ['nomor' => $settled->printedNumber()]);
        }

        return null;
    }

    /** The final Kuitansi of the invoice whose frozen snapshot says it was printed as settled (`pre_payment` false), if any. */
    public static function settledKuitansi(int $invoiceId): ?Document
    {
        return self::settledKuitansiOf([$invoiceId])->get($invoiceId);
    }

    /**
     * The final Kuitansi printed as settled, by invoice, for several invoices in one query (the billing stage reads it once).
     *
     * @param  list<int>  $invoiceIds
     * @return Collection<int, Document>
     */
    public static function settledKuitansiOf(array $invoiceIds): Collection
    {
        if ($invoiceIds === []) {
            return collect();
        }

        return Document::query()->where('type', 'KW')->where('source_type', 'invoice')->whereIn('source_id', $invoiceIds)->where('status', 'final')
            ->whereRaw("snapshot->'options'->>'pre_payment' = 'false'")->orderBy('id')->get()->unique('source_id')->keyBy('source_id');
    }

    /** Whether the invoice has a final, non-void receipt of one of its payments: its own Kuitansi then reads *Untuk proses pembayaran*. */
    public static function hasFinalReceipt(int $invoiceId): bool
    {
        return DB::table('documents')->where('type', self::TYPE)->where('source_type', 'payment')->where('status', 'final')
            ->whereIn('source_id', DB::table('payments')->where('invoice_id', $invoiceId)->select('id'))->exists();
    }

    /**
     * A-PAY-02: the receipt of a voided payment is voided with it, in the same transaction: a final one becomes *Batal*
     * with its number kept (never issued again) and a `voided` register entry, an open draft or revision draft is deleted.
     * The caller holds the project, invoice and payment locks.
     */
    public static function voidWithPayment(Payment $payment, string $reason, User $user): void
    {
        $why = __('billing.receipt_void_reason', ['alasan' => $reason]);
        $documents = Document::query()->where('source_type', 'payment')->where('source_id', $payment->id)->where('type', self::TYPE)->get();
        foreach ($documents->unique('lineage_id') as $document) {
            InvoiceDocuments::voidLineage($document, $why, $user);
        }
    }

    private static function isReceiptOf(Document $document, Payment $payment): bool
    {
        return $document->type === self::TYPE && $document->source_type === 'payment' && $document->source_id === $payment->id;
    }
}
