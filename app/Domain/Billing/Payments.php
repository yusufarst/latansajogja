<?php

namespace App\Domain\Billing;

use App\Domain\Attachments\ProjectUploads;
use App\Enums\Capability;
use App\Exceptions\IdempotencyMismatch;
use App\Models\Attachment;
use App\Models\CompanyBankAccount;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentDeduction;
use App\Models\Project;
use App\Models\User;
use App\Support\Activity;
use App\Support\BusinessDate;
use App\Support\Copy;
use App\Support\Tx;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Payments on a final invoice (BR-70–BR-75; A-PAY-01, A-PAY-02, A-PAY-03). A payment is a fact: it is recorded once
 * (idempotent on its `client_uuid`), never edited, and mistakes are voided with a reason and recorded again. Every
 * write runs under the project lock and then the invoice row lock (docs/02 §9), so two parallel payments never both
 * see the same remainder. Settled = cash + deductions and is above 0; the status is derived from the sums (BR-71).
 * Finalizing a Kuitansi or a Kuitansi Pembayaran never reaches this class (BR-75); voiding a payment does reach the
 * receipt of that payment ({@see PaymentReceipts}).
 */
final class Payments
{
    /**
     * A-PAY-01. Returns [payment, created].
     *
     * @param  array{client_uuid: string, received_date: string, cash_amount: int, method: string, bank_account_id: int|null, reference: string|null, deductions: list<array{type: string, amount: int, reference: string|null}>, overpayment_confirmed: bool}  $data
     * @return array{0: Payment, 1: bool}
     */
    public static function record(Invoice $invoice, array $data, ?UploadedFile $proof, User $user): array
    {
        if (($first = self::existing($invoice, $data)) !== null) {
            return [$first, false];
        }

        try {
            return Tx::run(function () use ($invoice, $data, $proof, $user): array {
                $project = InvoiceBilling::lockProject($invoice->project_id);
                /** @var Invoice $locked */
                $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
                if (($again = self::existing($locked, $data)) !== null) {
                    return [$again, false];
                }
                if ($locked->status !== 'final') {
                    throw ValidationException::withMessages(['invoice' => __('billing.payment_invoice_closed')]);
                }
                self::validate($locked, $data);
                $deductions = array_sum(array_column($data['deductions'], 'amount'));
                $settled = $data['cash_amount'] + $deductions;
                $remaining = (int) (InvoiceBalances::row($locked->id)->remaining ?? $locked->total);
                if ($settled > $remaining && ! $data['overpayment_confirmed']) {
                    throw ValidationException::withMessages(['overpayment_confirmed' => __('billing.payment_over_confirm')]);
                }

                $attachment = $proof === null ? null : self::storeProof($project, $proof, $data, $user);
                $payment = new Payment([
                    'received_date' => $data['received_date'],
                    'cash_amount' => $data['cash_amount'],
                    'method' => $data['method'],
                    'bank_account_id' => $data['bank_account_id'],
                    'reference' => $data['reference'],
                    'proof_attachment_id' => $attachment?->id,
                    'overpayment_confirmed' => $settled > $remaining,
                    'status' => 'active',
                ]);
                $payment->forceFill([
                    'company_id' => $locked->company_id,
                    'project_id' => $locked->project_id,
                    'invoice_id' => $locked->id,
                    'client_uuid' => $data['client_uuid'],
                    'created_by' => $user->id,
                ])->save();
                foreach ($data['deductions'] as $deduction) {
                    $row = new PaymentDeduction(['type' => $deduction['type'], 'amount' => $deduction['amount'], 'reference' => $deduction['reference']]);
                    $row->forceFill(['payment_id' => $payment->id])->save();
                }
                if ($locked->billed_date === null) {
                    // BR-63: money that arrives for an unbilled invoice makes it billed on the payment date.
                    $locked->forceFill([
                        'billed_date' => $data['received_date'],
                        'due_date' => InvoiceBilling::defaultDue($locked, $data['received_date']),
                    ])->save();
                }
                Activity::log('A-PAY-01', $payment, array_filter([
                    'cash' => [null, $data['cash_amount']],
                    'deductions' => $deductions > 0 ? [null, $deductions] : null,
                    'received_date' => [null, $data['received_date']],
                    'overpayment' => $payment->overpayment_confirmed ? [null, true] : null,
                ], fn ($v) => $v !== null), companyId: $locked->company_id, projectId: $locked->project_id, userId: $user->id);

                return [$payment, true];
            });
        } catch (UniqueConstraintViolationException $e) {
            return [self::existing($invoice, $data) ?? throw $e, false];
        }
    }

    /** A-PAY-02: the payment and its deductions count no more; the proof file stays. A write-off is voided only with receivables.writeoff. */
    public static function void(Payment $payment, string $reason, User $user): Payment
    {
        return Tx::run(function () use ($payment, $reason, $user): Payment {
            InvoiceBilling::lockProject($payment->project_id);
            Invoice::query()->whereKey($payment->invoice_id)->lockForUpdate()->firstOrFail();
            /** @var Payment $locked */
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            // JOGJA-NEW-02: undoing a write-off is as much the owner's decision as making it (A-PAY-03, BR-72).
            $writtenOff = (int) $locked->deductions()->where('type', 'penghapusan')->sum('amount');
            if ($writtenOff > 0 && ! $user->hasCapability(Capability::ReceivablesWriteoff)) {
                abort(403);
            }
            if ($locked->status !== 'active') {
                throw ValidationException::withMessages(['payment' => __('billing.payment_not_active')]);
            }
            $locked->forceFill(['status' => 'void', 'void_reason' => $reason, 'voided_at' => now(), 'voided_by' => $user->id])->save();
            // JOGJA-GAP-021: the receipt of the payment goes with it (a final one becomes *Batal*, a draft is removed).
            PaymentReceipts::voidWithPayment($locked, $reason, $user);
            Activity::log('A-PAY-02', $locked, array_filter([
                'status' => ['active', 'void'],
                'cash' => [$locked->cash_amount, null],
                'write_off' => $writtenOff > 0 ? [$writtenOff, null] : null,
            ], fn ($v) => $v !== null), reason: $reason, companyId: $locked->company_id, projectId: $locked->project_id, userId: $user->id);

            return $locked;
        });
    }

    /**
     * A-PAY-03: the owner writes the whole remaining receivable off (BR-72): a payment with no cash and one
     * *Penghapusan piutang* deduction equal to the remainder, so the invoice becomes *Lunas* while the amount is
     * reported as a loss, never as cash. `$expected`, when given, is the remainder the owner saw; a different one refuses the write.
     *
     * @return array{0: Payment, 1: bool}
     */
    public static function writeOff(Invoice $invoice, string $uuid, ?int $expected, string $reason, ?string $date, User $user): array
    {
        $first = Payment::query()->where('client_uuid', $uuid)->first();
        if ($first !== null) {
            return $first->invoice_id === $invoice->id && $first->cash_amount === 0 ? [$first, false] : throw new IdempotencyMismatch;
        }
        $received = $date ?? BusinessDate::today();
        if (BusinessDate::isFuture($received)) {
            throw ValidationException::withMessages(['received_date' => __('billing.payment_future')]);
        }

        try {
            return Tx::run(function () use ($invoice, $uuid, $expected, $reason, $received, $user): array {
                InvoiceBilling::lockProject($invoice->project_id);
                /** @var Invoice $locked */
                $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
                if ($locked->status !== 'final') {
                    throw ValidationException::withMessages(['invoice' => __('billing.payment_invoice_closed')]);
                }
                if ($locked->billed_date === null) {
                    throw ValidationException::withMessages(['invoice' => __('billing.writeoff_not_billed')]);
                }
                $remaining = InvoiceBalances::remaining($locked);
                if ($remaining <= 0) {
                    throw ValidationException::withMessages(['invoice' => Copy::action('A-PAY-03', 'disabled_reason')]);
                }
                if ($expected !== null && $remaining !== $expected) {
                    throw ValidationException::withMessages(['expected' => __('billing.writeoff_changed')]);
                }
                $payment = new Payment([
                    'received_date' => $received,
                    'cash_amount' => 0,
                    'method' => 'lainnya',
                    'bank_account_id' => null,
                    'reference' => null,
                    'overpayment_confirmed' => false,
                    'status' => 'active',
                ]);
                $payment->forceFill([
                    'company_id' => $locked->company_id,
                    'project_id' => $locked->project_id,
                    'invoice_id' => $locked->id,
                    'client_uuid' => $uuid,
                    'created_by' => $user->id,
                ])->save();
                $row = new PaymentDeduction(['type' => 'penghapusan', 'amount' => $remaining, 'note' => $reason]);
                $row->forceFill(['payment_id' => $payment->id])->save();
                Activity::log('A-PAY-03', $payment, ['write_off' => [null, $remaining], 'received_date' => [null, $received]], reason: $reason,
                    companyId: $locked->company_id, projectId: $locked->project_id, userId: $user->id);

                return [$payment, true];
            });
        } catch (UniqueConstraintViolationException $e) {
            $first = Payment::query()->where('client_uuid', $uuid)->first();

            return $first !== null && $first->invoice_id === $invoice->id ? [$first, false] : throw $e;
        }
    }

    /** The proof is a project upload of kind *Bukti transfer*; a refused file is reported on the form's `proof` field. */
    private static function storeProof(Project $project, UploadedFile $proof, array $data, User $user): Attachment
    {
        try {
            return ProjectUploads::store($project, $proof, 'bukti_transfer', $user, [
                'reference_number' => $data['reference'],
                'reference_date' => $data['received_date'],
            ]);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['proof' => __('billing.payment_proof_invalid')]);
        }
    }

    /** The checks of BR-70 that need the invoice: dates, deductions, the bank account of the invoice's company. */
    private static function validate(Invoice $invoice, array $data): void
    {
        $errors = [];
        if (BusinessDate::isFuture($data['received_date'])) {
            $errors['received_date'] = __('billing.payment_future');
        }
        $deductions = array_sum(array_column($data['deductions'], 'amount'));
        if ($data['cash_amount'] + $deductions <= 0) {
            $errors['cash_amount'] = Copy::action('A-PAY-01', 'disabled_reason');
        }
        foreach ($data['deductions'] as $i => $deduction) {
            if (! array_key_exists($deduction['type'], Payment::DEDUCTION_LABELS)) {
                $errors["deductions.{$i}.type"] = __('billing.payment_deduction_type');
            } elseif ($deduction['type'] === 'penghapusan') {
                $errors["deductions.{$i}.type"] = __('billing.payment_deduction_writeoff');
            }
            if ($deduction['amount'] < 1) {
                $errors["deductions.{$i}.amount"] = __('billing.payment_deduction_amount');
            }
        }
        if ($data['method'] === 'transfer' && $data['bank_account_id'] === null) {
            $errors['bank_account_id'] = __('billing.payment_transfer_bank');
        }
        if ($data['bank_account_id'] !== null && ! CompanyBankAccount::query()->whereKey($data['bank_account_id'])
            ->where('company_id', $invoice->company_id)->exists()) {
            $errors['bank_account_id'] = __('billing.payment_bank_invalid');
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** The payment this `client_uuid` already recorded, or a 409 when it was made with other data. */
    private static function existing(Invoice $invoice, array $data): ?Payment
    {
        $first = Payment::query()->where('client_uuid', $data['client_uuid'])->with('deductions')->first();
        if ($first === null) {
            return null;
        }
        $same = $first->invoice_id === $invoice->id
            && $first->received_date->toDateString() === $data['received_date']
            && $first->cash_amount === $data['cash_amount']
            && $first->method === $data['method']
            && $first->bank_account_id === $data['bank_account_id']
            && $first->reference === $data['reference']
            && self::signature($first->deductions->map(fn (PaymentDeduction $d) => ['type' => $d->type, 'amount' => (int) $d->amount, 'reference' => $d->reference])->all()) === self::signature($data['deductions']);
        if (! $same) {
            throw new IdempotencyMismatch;
        }

        return $first;
    }

    /** @param  list<array{type: string, amount: int, reference: string|null}>  $deductions */
    private static function signature(array $deductions): string
    {
        $rows = array_map(fn (array $d) => $d['type'].'|'.$d['amount'].'|'.($d['reference'] ?? ''), $deductions);
        sort($rows);

        return implode(';', $rows);
    }

    /** The derived status label of an invoice after a payment change: `Lunas`, `Dibayar sebagian`, … */
    public static function statusLabel(int $invoiceId): string
    {
        return InvoiceBalances::STATUS_LABELS[InvoiceBalances::row($invoiceId)->payment_status ?? 'unpaid'] ?? '';
    }
}
