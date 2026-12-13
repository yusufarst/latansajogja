<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Money (cash, and one deduction) received on an opening receivable (docs/03-DATABASE.md §3.7; BR-78). It is a fact:
 * never edited, only voided with a reason (a trigger allows nothing else). Company-owned: out of scope = 404.
 *
 * @property int $id
 * @property int $company_id
 * @property int $opening_receivable_id
 * @property Carbon $received_date
 * @property int $cash_amount
 * @property string|null $deduction_type
 * @property int $deduction_amount
 * @property string $method
 * @property int|null $bank_account_id
 * @property string|null $reference
 * @property bool $overpayment_confirmed
 * @property string $status
 * @property string|null $void_reason
 * @property Carbon|null $voided_at
 * @property int|null $voided_by
 * @property string $client_uuid
 * @property int|null $created_by
 */
class OpeningReceivableCollection extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id', 'company_id', 'opening_receivable_id', 'client_uuid', 'created_by', 'created_at'];

    protected function casts(): array
    {
        return [
            'received_date' => 'date:Y-m-d',
            'cash_amount' => 'integer',
            'deduction_amount' => 'integer',
            'overpayment_confirmed' => 'boolean',
            'voided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<OpeningReceivable, $this> */
    public function openingReceivable(): BelongsTo
    {
        return $this->belongsTo(OpeningReceivable::class);
    }

    /** @return BelongsTo<CompanyBankAccount, $this> */
    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(CompanyBankAccount::class, 'bank_account_id');
    }

    /** Cash plus the deduction (BR-70). */
    public function settled(): int
    {
        return $this->cash_amount + $this->deduction_amount;
    }

    /** The deduction of a write-off (BR-72): the owner's decision, never cash. */
    public function isWriteOff(): bool
    {
        return $this->deduction_type === 'penghapusan';
    }

    public function deductionLabel(): ?string
    {
        return $this->deduction_type === null ? null : (Payment::DEDUCTION_LABELS[$this->deduction_type] ?? $this->deduction_type);
    }

    /** @param  Builder<self>  $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->whereIn('opening_receivable_collections.company_id', $user->companyIds());
    }

    public function resolveRouteBinding($value, $field = null): ?self
    {
        $user = auth()->user();

        return $user instanceof User
            ? self::query()->visibleTo($user)->where($field ?? 'id', $value)->first()
            : null;
    }
}
