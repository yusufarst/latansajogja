<?php

namespace App\Domain\Billing;

use App\Domain\Numbering\RecordNumber;
use App\Exceptions\IdempotencyMismatch;
use App\Models\Client;
use App\Models\Company;
use App\Models\OpeningReceivable;
use App\Models\OpeningReceivableCollection;
use App\Models\Project;
use App\Models\User;
use App\Support\Activity;
use App\Support\BusinessDate;
use App\Support\Tx;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Opening receivables (*Piutang awal*, BR-76–BR-79; A-OAR-01, A-OAR-02): the balance a client still owed on a date before this
 * app, recorded once and idempotent on its `client_uuid`. It is a fact, never an invoice: it takes an internal number
 * `PA-{company}-{year}-{seq}` from {@see RecordNumber} (never a document number, BR-33), stores only the outstanding amount (no
 * PPN is recalculated, BR-76) and is never edited; a mistake is voided with a reason, and only while it has no active
 * collection. The same legacy reference of one client of one company is recorded once (BR-79). Every write runs under the
 * project lock (when a project is named) and then the row lock of the record, in the order of docs/02 §9.
 */
final class OpeningReceivables
{
    /**
     * A-OAR-01. Returns [opening receivable, created].
     *
     * @param  array{client_uuid: string, company_id: int, client_id: int, project_id: int|null, legacy_reference: string|null, effective_date: string, amount: int, due_date: string|null, notes: string|null}  $data
     * @return array{0: OpeningReceivable, 1: bool}
     */
    public static function record(array $data, User $user): array
    {
        if (($first = self::existing($data)) !== null) {
            return [$first, false];
        }

        try {
            return Tx::run(function () use ($data, $user): array {
                $project = $data['project_id'] === null ? null
                    : Project::query()->whereKey($data['project_id'])->lock('for no key update')->first();
                $company = Company::query()->whereKey($data['company_id'])->lock('for share')->firstOrFail();
                if (($again = self::existing($data)) !== null) {
                    return [$again, false];
                }
                self::validate($data, $company, $project);

                $number = RecordNumber::openingReceivable($company, (int) substr(BusinessDate::today(), 0, 4));
                $receivable = new OpeningReceivable([
                    'legacy_reference' => $data['legacy_reference'],
                    'effective_date' => $data['effective_date'],
                    'amount' => $data['amount'],
                    'due_date' => $data['due_date'],
                    'notes' => $data['notes'],
                    'status' => 'active',
                ]);
                $receivable->forceFill([
                    'company_id' => $company->id,
                    'client_id' => $data['client_id'],
                    'project_id' => $project?->id,
                    'number' => $number,
                    'client_uuid' => $data['client_uuid'],
                    'created_by' => $user->id,
                ])->save();
                Activity::log('A-OAR-01', $receivable, array_filter([
                    'number' => [null, $number],
                    'client_id' => [null, $data['client_id']],
                    'project_id' => $project === null ? null : [null, $project->id],
                    'legacy_reference' => $data['legacy_reference'] === null ? null : [null, $data['legacy_reference']],
                    'effective_date' => [null, $data['effective_date']],
                    'amount' => [null, $data['amount']],
                    'due_date' => $data['due_date'] === null ? null : [null, $data['due_date']],
                ], fn ($v) => $v !== null), companyId: $company->id, projectId: $project?->id, userId: $user->id);

                return [$receivable, true];
            });
        } catch (ValidationException $e) {
            // A parallel request with the same `client_uuid` may commit between the check above and validate(), whose
            // duplicate-reference rule then sees that very record: the request is a replay, not a duplicate.
            if (($first = self::existing($data)) !== null) {
                return [$first, false];
            }
            throw $e;
        } catch (UniqueConstraintViolationException $e) {
            if (($first = self::existing($data)) !== null) {
                return [$first, false];
            }
            // A parallel request recorded the same legacy reference first: the whole transaction, number included, rolled back.
            if (str_contains($e->getMessage(), 'opening_receivables_legacy_unique')) {
                throw ValidationException::withMessages(['legacy_reference' => __('billing.opening_duplicate')]);
            }
            throw $e;
        }
    }

    /** A-OAR-02: the record counts no more; only while it has no active collection (its number stays used). */
    public static function void(OpeningReceivable $receivable, string $reason, User $user): OpeningReceivable
    {
        return Tx::run(function () use ($receivable, $reason, $user): OpeningReceivable {
            /** @var OpeningReceivable $locked */
            $locked = OpeningReceivable::query()->whereKey($receivable->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'active') {
                throw ValidationException::withMessages(['opening_receivable' => __('billing.opening_not_active')]);
            }
            if (OpeningReceivableCollection::query()->where('opening_receivable_id', $locked->id)->where('status', 'active')->exists()) {
                throw ValidationException::withMessages(['opening_receivable' => __('billing.opening_void_collected')]);
            }
            $locked->forceFill(['status' => 'void', 'void_reason' => $reason, 'voided_at' => now(), 'voided_by' => $user->id])->save();
            Activity::log('A-OAR-02', $locked, ['status' => ['active', 'void'], 'amount' => [$locked->amount, null]], reason: $reason,
                companyId: $locked->company_id, projectId: $locked->project_id, userId: $user->id);

            return $locked;
        });
    }

    /** The row of `opening_receivable_balances` (active records only). */
    public static function balance(int $openingReceivableId): ?object
    {
        return DB::table('opening_receivable_balances')->where('opening_receivable_id', $openingReceivableId)->first();
    }

    /** The unpaid balance, negative when overpaid; 0 for a record that is not active. */
    public static function remaining(int $openingReceivableId): int
    {
        return (int) (self::balance($openingReceivableId)->remaining ?? 0);
    }

    /** The derived status label after a change: `Lunas`, `Dibayar sebagian`, … (BR-71). */
    public static function statusLabel(int $openingReceivableId): string
    {
        return InvoiceBalances::STATUS_LABELS[self::balance($openingReceivableId)->payment_status ?? 'unpaid'] ?? '';
    }

    /** The checks that need the rows: dates, an active client, the project of the same company and client, the duplicate. */
    private static function validate(array $data, Company $company, ?Project $project): void
    {
        $errors = [];
        if (! $company->is_active) {
            $errors['company_id'] = __('billing.opening_company_inactive');
        }
        if (BusinessDate::isFuture($data['effective_date'])) {
            $errors['effective_date'] = __('billing.opening_future');
        }
        if ($data['due_date'] !== null && $data['due_date'] < $data['effective_date']) {
            $errors['due_date'] = __('billing.opening_due_before');
        }
        $client = Client::query()->find($data['client_id']);
        if ($client === null || ! $client->is_active) {
            $errors['client_id'] = __('billing.opening_client_invalid');
        }
        if ($data['project_id'] !== null && ($project === null || $project->company_id !== $company->id || $project->client_id !== $data['client_id'])) {
            $errors['project_id'] = __('billing.opening_project_invalid');
        }
        if ($data['legacy_reference'] !== null && OpeningReceivable::query()->where('company_id', $company->id)->where('client_id', $data['client_id'])
            ->where('status', 'active')->whereRaw('lower(btrim(legacy_reference)) = lower(btrim(?))', [$data['legacy_reference']])->exists()) {
            $errors['legacy_reference'] = __('billing.opening_duplicate');
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** The record this `client_uuid` already made, or a 409 when it was made with other data (or in another company). */
    private static function existing(array $data): ?OpeningReceivable
    {
        $first = OpeningReceivable::query()->where('client_uuid', $data['client_uuid'])->first();
        if ($first === null) {
            return null;
        }
        $same = $first->company_id === $data['company_id']
            && $first->client_id === $data['client_id']
            && $first->project_id === $data['project_id']
            && $first->legacy_reference === $data['legacy_reference']
            && $first->effective_date->toDateString() === $data['effective_date']
            && $first->amount === $data['amount']
            && $first->due_date?->toDateString() === $data['due_date']
            && $first->notes === $data['notes'];
        if (! $same) {
            throw new IdempotencyMismatch;
        }

        return $first;
    }
}
