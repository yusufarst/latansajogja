<?php

namespace App\Domain\Billing;

use App\Enums\Capability;
use App\Exceptions\IdempotencyMismatch;
use App\Models\CompanyBankAccount;
use App\Models\OpeningReceivable;
use App\Models\OpeningReceivableCollection;
use App\Models\Payment;
use App\Models\User;
use App\Support\Activity;
use App\Support\BusinessDate;
use App\Support\Copy;
use App\Support\Tx;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * Collections on an opening receivable (BR-78; A-OAR-03, A-OAR-04): cash received and at most one deduction (BR-72), the
 * same facts as a payment on an invoice. A collection is recorded once (idempotent on its `client_uuid`), never edited, and a
 * mistake is voided with a reason and recorded again. Every write runs under the row lock of its opening receivable, so two
 * parallel collections never both see the same remainder and a collection never lands on a record being voided. Settled =
 * cash + deduction and is above 0; a write-off (*Penghapusan piutang*) carries no cash, never exceeds the remainder and, like
 * its void, is the owner's decision (`receivables.writeoff`, JOGJA-NEW-02).
 */
final class OpeningReceivableCollections
{
    /**
     * A-OAR-03. Returns [collection, created].
     *
     * @param  array{client_uuid: string, received_date: string, cash_amount: int, deduction_type: string|null, deduction_amount: int, method: string, bank_account_id: int|null, reference: string|null, overpayment_confirmed: bool}  $data
     * @return array{0: OpeningReceivableCollection, 1: bool}
     */
    public static function record(OpeningReceivable $receivable, array $data, User $user): array
    {
        if (($first = self::existing($receivable, $data)) !== null) {
            return [$first, false];
        }
        if ($data['deduction_type'] === 'penghapusan' && ! $user->hasCapability(Capability::ReceivablesWriteoff)) {
            abort(403);
        }

        try {
            return Tx::run(function () use ($receivable, $data, $user): array {
                /** @var OpeningReceivable $locked */
                $locked = OpeningReceivable::query()->whereKey($receivable->id)->lockForUpdate()->firstOrFail();
                if (($again = self::existing($locked, $data)) !== null) {
                    return [$again, false];
                }
                if ($locked->status !== 'active') {
                    throw ValidationException::withMessages(['opening_receivable' => __('billing.opening_not_active')]);
                }
                self::validate($locked, $data);
                $settled = $data['cash_amount'] + $data['deduction_amount'];
                $remaining = OpeningReceivables::remaining($locked->id);
                if ($data['deduction_type'] === 'penghapusan' && $data['deduction_amount'] > $remaining) {
                    throw ValidationException::withMessages(['deduction_amount' => __('billing.opening_writeoff_over')]);
                }
                if ($settled > $remaining && ! $data['overpayment_confirmed']) {
                    throw ValidationException::withMessages(['overpayment_confirmed' => __('billing.opening_over_confirm')]);
                }

                $collection = new OpeningReceivableCollection([
                    'received_date' => $data['received_date'],
                    'cash_amount' => $data['cash_amount'],
                    'deduction_type' => $data['deduction_type'],
                    'deduction_amount' => $data['deduction_amount'],
                    'method' => $data['method'],
                    'bank_account_id' => $data['bank_account_id'],
                    'reference' => $data['reference'],
                    'overpayment_confirmed' => $settled > $remaining,
                    'status' => 'active',
                ]);
                $collection->forceFill([
                    'company_id' => $locked->company_id,
                    'opening_receivable_id' => $locked->id,
                    'client_uuid' => $data['client_uuid'],
                    'created_by' => $user->id,
                ])->save();
                $writeOff = $data['deduction_type'] === 'penghapusan';
                Activity::log('A-OAR-03', $collection, array_filter([
                    'cash' => [null, $data['cash_amount']],
                    'deductions' => $data['deduction_amount'] > 0 && ! $writeOff ? [null, $data['deduction_amount']] : null,
                    'write_off' => $writeOff ? [null, $data['deduction_amount']] : null,
                    'received_date' => [null, $data['received_date']],
                    'overpayment' => $collection->overpayment_confirmed ? [null, true] : null,
                ], fn ($v) => $v !== null), companyId: $locked->company_id, projectId: $locked->project_id, userId: $user->id);

                return [$collection, true];
            });
        } catch (UniqueConstraintViolationException $e) {
            return [self::existing($receivable, $data) ?? throw $e, false];
        }
    }

    /** A-OAR-04: the collection counts no more. A write-off is voided only with `receivables.writeoff` (JOGJA-NEW-02, BR-72). */
    public static function void(OpeningReceivableCollection $collection, string $reason, User $user): OpeningReceivableCollection
    {
        return Tx::run(function () use ($collection, $reason, $user): OpeningReceivableCollection {
            /** @var OpeningReceivable $receivable */
            $receivable = OpeningReceivable::query()->whereKey($collection->opening_receivable_id)->lockForUpdate()->firstOrFail();
            /** @var OpeningReceivableCollection $locked */
            $locked = OpeningReceivableCollection::query()->whereKey($collection->id)->lockForUpdate()->firstOrFail();
            if ($locked->isWriteOff() && ! $user->hasCapability(Capability::ReceivablesWriteoff)) {
                abort(403);
            }
            if ($locked->status !== 'active') {
                throw ValidationException::withMessages(['collection' => __('billing.opening_collection_not_active')]);
            }
            $locked->forceFill(['status' => 'void', 'void_reason' => $reason, 'voided_at' => now(), 'voided_by' => $user->id])->save();
            Activity::log('A-OAR-04', $locked, array_filter([
                'status' => ['active', 'void'],
                'cash' => [$locked->cash_amount, null],
                'deductions' => $locked->deduction_amount > 0 && ! $locked->isWriteOff() ? [$locked->deduction_amount, null] : null,
                'write_off' => $locked->isWriteOff() ? [$locked->deduction_amount, null] : null,
            ], fn ($v) => $v !== null), reason: $reason, companyId: $locked->company_id, projectId: $receivable->project_id, userId: $user->id);

            return $locked;
        });
    }

    /** The checks of BR-70 that need the record: dates, one deduction, the bank account of its company. */
    private static function validate(OpeningReceivable $receivable, array $data): void
    {
        $errors = [];
        if (BusinessDate::isFuture($data['received_date'])) {
            $errors['received_date'] = __('billing.payment_future');
        } elseif ($data['received_date'] < $receivable->effective_date->toDateString()) {
            $errors['received_date'] = __('billing.opening_received_before');
        }
        if ($data['cash_amount'] + $data['deduction_amount'] <= 0) {
            $errors['cash_amount'] = Copy::action('A-OAR-03', 'disabled_reason');
        }
        if ($data['deduction_type'] === null && $data['deduction_amount'] > 0) {
            $errors['deduction_type'] = __('billing.payment_deduction_type');
        }
        if ($data['deduction_type'] !== null) {
            if (! array_key_exists($data['deduction_type'], Payment::DEDUCTION_LABELS)) {
                $errors['deduction_type'] = __('billing.payment_deduction_type');
            } elseif ($data['deduction_amount'] < 1) {
                $errors['deduction_amount'] = __('billing.payment_deduction_amount');
            } elseif ($data['deduction_type'] === 'penghapusan' && $data['cash_amount'] > 0) {
                $errors['deduction_amount'] = __('billing.opening_writeoff_cash');
            }
        }
        if ($data['method'] === 'transfer' && $data['bank_account_id'] === null) {
            $errors['bank_account_id'] = __('billing.payment_transfer_bank');
        }
        if ($data['bank_account_id'] !== null && ! CompanyBankAccount::query()->whereKey($data['bank_account_id'])
            ->where('company_id', $receivable->company_id)->exists()) {
            $errors['bank_account_id'] = __('billing.opening_bank_invalid');
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** The collection this `client_uuid` already recorded, or a 409 when it was made with other data. */
    private static function existing(OpeningReceivable $receivable, array $data): ?OpeningReceivableCollection
    {
        $first = OpeningReceivableCollection::query()->where('client_uuid', $data['client_uuid'])->first();
        if ($first === null) {
            return null;
        }
        $same = $first->opening_receivable_id === $receivable->id
            && $first->received_date->toDateString() === $data['received_date']
            && $first->cash_amount === $data['cash_amount']
            && $first->deduction_type === $data['deduction_type']
            && $first->deduction_amount === $data['deduction_amount']
            && $first->method === $data['method']
            && $first->bank_account_id === $data['bank_account_id']
            && $first->reference === $data['reference'];
        if (! $same) {
            throw new IdempotencyMismatch;
        }

        return $first;
    }
}
