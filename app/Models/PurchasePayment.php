<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A payment to the supplier of a purchase (docs/03-DATABASE.md §3.8; BR-81). It is a fact: never edited, only voided
 * with a reason (a trigger allows nothing else). Company-owned: out of scope = 404.
 *
 * @property int $id
 * @property int $company_id
 * @property int $purchase_id
 * @property Carbon $paid_date
 * @property int $amount
 * @property string $method
 * @property string|null $reference
 * @property int|null $proof_attachment_id
 * @property string $status
 * @property string|null $void_reason
 * @property Carbon|null $voided_at
 * @property int|null $voided_by
 * @property string $client_uuid
 * @property int|null $created_by
 */
class PurchasePayment extends Model
{
    public const UPDATED_AT = null;

    /** The methods of an invoice payment (BR-70), the same list in the same order. */
    public const METHOD_LABELS = Payment::METHOD_LABELS;

    /** BR-81, docs/03 §4. */
    public const BALANCE_LABELS = ['unpaid' => 'Belum dibayar', 'partial' => 'Dibayar sebagian', 'paid' => 'Lunas'];

    protected $guarded = ['id', 'company_id', 'purchase_id', 'client_uuid', 'created_by', 'created_at'];

    protected function casts(): array
    {
        return [
            'paid_date' => 'date:Y-m-d',
            'amount' => 'integer',
            'voided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Purchase, $this> */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    /** @return BelongsTo<Attachment, $this> */
    public function proof(): BelongsTo
    {
        return $this->belongsTo(Attachment::class, 'proof_attachment_id');
    }

    /** @param  Builder<self>  $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->whereIn('purchase_payments.company_id', $user->companyIds());
    }

    public function resolveRouteBinding($value, $field = null): ?self
    {
        $user = auth()->user();

        return $user instanceof User
            ? self::query()->visibleTo($user)->where($field ?? 'id', $value)->first()
            : null;
    }
}
