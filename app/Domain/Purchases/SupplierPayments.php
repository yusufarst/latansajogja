<?php

namespace App\Domain\Purchases;

use App\Domain\Attachments\ProjectUploads;
use App\Exceptions\IdempotencyMismatch;
use App\Models\Attachment;
use App\Models\Project;
use App\Models\Purchase;
use App\Models\PurchasePayment;
use App\Models\User;
use App\Support\Activity;
use App\Support\BusinessDate;
use App\Support\Tx;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Payments to the supplier of a purchase (BR-81; A-PUR-05, A-PUR-06). A payment is a fact: it is recorded once
 * (idempotent on its `client_uuid`), never edited, and a mistake is voided with a reason and recorded again. Every write
 * runs under the project lock (when the purchase has a project) and then the purchase row lock, the order of
 * *Batalkan pembelian* (A-PUR-07), so a payment and a cancellation never both pass. The status is derived by the
 * `purchase_balances` view.
 */
final class SupplierPayments
{
    /**
     * A-PUR-05. Returns [payment, created].
     *
     * @param  array{client_uuid: string, paid_date: string, amount: int, method: string, reference: string|null, overpayment_confirmed: bool}  $data
     * @return array{0: PurchasePayment, 1: bool}
     */
    public static function record(Purchase $purchase, array $data, ?UploadedFile $proof, User $user): array
    {
        if (($first = self::existing($purchase, $data)) !== null) {
            return [$first, false];
        }
        if (BusinessDate::isFuture($data['paid_date'])) {
            throw ValidationException::withMessages(['paid_date' => __('purchases.payment_future')]);
        }
        if ($proof !== null && $purchase->project_id === null) {
            throw ValidationException::withMessages(['proof' => __('purchases.payment_proof_project')]);
        }

        try {
            return Tx::run(function () use ($purchase, $data, $proof, $user): array {
                $project = self::lockProject($purchase);
                $locked = self::lockPurchase($purchase);
                if (($again = self::existing($locked, $data)) !== null) {
                    return [$again, false];
                }
                if ($locked->status === 'cancelled') {
                    throw ValidationException::withMessages(['purchase' => __('purchases.cancelled')]);
                }
                $remaining = self::remaining($locked->id);
                $over = $data['amount'] > $remaining;
                if ($over && ! $data['overpayment_confirmed']) {
                    throw ValidationException::withMessages(['overpayment_confirmed' => __('purchases.payment_over_confirm')]);
                }

                $attachment = $proof === null || $project === null ? null : self::storeProof($project, $proof, $data, $user);
                $payment = new PurchasePayment([
                    'paid_date' => $data['paid_date'],
                    'amount' => $data['amount'],
                    'method' => $data['method'],
                    'reference' => $data['reference'],
                    'proof_attachment_id' => $attachment?->id,
                    'status' => 'active',
                ]);
                $payment->forceFill([
                    'company_id' => $locked->company_id,
                    'purchase_id' => $locked->id,
                    'client_uuid' => $data['client_uuid'],
                    'created_by' => $user->id,
                ])->save();
                Activity::log('A-PUR-05', $payment, array_filter([
                    'amount' => [null, $data['amount']],
                    'paid_date' => [null, $data['paid_date']],
                    'overpayment' => $over ? [null, $data['amount'] - max(0, $remaining)] : null,
                ], fn ($v) => $v !== null), companyId: $locked->company_id, projectId: $locked->project_id, userId: $user->id);

                return [$payment, true];
            });
        } catch (UniqueConstraintViolationException $e) {
            return [self::existing($purchase, $data) ?? throw $e, false];
        }
    }

    /** A-PUR-06: the payment counts no more; its proof file stays. */
    public static function void(PurchasePayment $payment, string $reason, User $user): PurchasePayment
    {
        return Tx::run(function () use ($payment, $reason, $user): PurchasePayment {
            $purchase = Purchase::query()->findOrFail($payment->purchase_id);
            self::lockProject($purchase);
            self::lockPurchase($purchase);
            /** @var PurchasePayment $locked */
            $locked = PurchasePayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'active') {
                throw ValidationException::withMessages(['payment' => __('purchases.payment_not_active')]);
            }
            $locked->forceFill(['status' => 'void', 'void_reason' => $reason, 'voided_at' => now(), 'voided_by' => $user->id])->save();
            Activity::log('A-PUR-06', $locked, ['status' => ['active', 'void'], 'amount' => [$locked->amount, null]], reason: $reason,
                companyId: $locked->company_id, projectId: $purchase->project_id, userId: $user->id);

            return $locked;
        });
    }

    /** What is still owed on a purchase: its total less its active payments (negative when overpaid; 0 when cancelled). */
    public static function remaining(int $purchaseId): int
    {
        return (int) (DB::table('purchase_balances')->where('purchase_id', $purchaseId)->value('remaining') ?? 0);
    }

    /** Whether a purchase has an active supplier payment (A-PUR-07 stays disabled while it has). */
    public static function hasActive(int $purchaseId): bool
    {
        return PurchasePayment::query()->where('purchase_id', $purchaseId)->where('status', 'active')->exists();
    }

    /** The project row of a project purchase, locked first (lock order 1, docs/02 §9). */
    private static function lockProject(Purchase $purchase): ?Project
    {
        return $purchase->project_id === null ? null
            : Project::query()->whereKey($purchase->project_id)->lock('for no key update')->first();
    }

    private static function lockPurchase(Purchase $purchase): Purchase
    {
        /** @var Purchase $locked */
        $locked = Purchase::query()->whereKey($purchase->id)->lockForUpdate()->firstOrFail();

        return $locked;
    }

    /** The proof is a project upload of kind *Bukti transfer*; a refused file is reported on the form's `proof` field. */
    private static function storeProof(Project $project, UploadedFile $proof, array $data, User $user): Attachment
    {
        try {
            return ProjectUploads::store($project, $proof, 'bukti_transfer', $user, [
                'reference_number' => $data['reference'],
                'reference_date' => $data['paid_date'],
            ]);
        } catch (ValidationException) {
            throw ValidationException::withMessages(['proof' => __('purchases.payment_proof_invalid')]);
        }
    }

    /** The payment this `client_uuid` already recorded, or a 409 when it was made with other data. */
    private static function existing(Purchase $purchase, array $data): ?PurchasePayment
    {
        $first = PurchasePayment::query()->where('client_uuid', $data['client_uuid'])->first();
        if ($first === null) {
            return null;
        }
        $same = $first->purchase_id === $purchase->id
            && $first->paid_date->toDateString() === $data['paid_date']
            && $first->amount === $data['amount']
            && $first->method === $data['method']
            && $first->reference === $data['reference'];
        if (! $same) {
            throw new IdempotencyMismatch;
        }

        return $first;
    }
}
