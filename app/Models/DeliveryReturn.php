<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A return (*Retur*, BR-54, D-24) recorded on a received goods delivery. Company-owned: it binds only inside the
 * user's company scope (out of scope = 404). A posted return only goes to cancelled (trigger).
 *
 * @property Carbon $return_date
 */
class DeliveryReturn extends Model
{
    public const UPDATED_AT = null;

    public const REASON_LABELS = ['damaged' => 'Rusak', 'wrong_item' => 'Salah kirim', 'excess' => 'Kelebihan kirim', 'other' => 'Lainnya'];

    public const STATUS_LABELS = ['posted' => 'Tercatat', 'cancelled' => 'Dibatalkan'];

    protected $guarded = ['id', 'company_id', 'project_id', 'delivery_id', 'number', 'client_uuid', 'created_by', 'created_at'];

    protected function casts(): array
    {
        return ['return_date' => 'date:Y-m-d', 'cancelled_at' => 'datetime', 'sequence' => 'integer'];
    }

    /** @return BelongsTo<Delivery, $this> */
    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class);
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return HasMany<DeliveryReturnLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(DeliveryReturnLine::class)->orderBy('id');
    }

    /** @param  Builder<self>  $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->whereIn('delivery_returns.company_id', $user->companyIds());
    }

    public function resolveRouteBinding($value, $field = null): ?self
    {
        $user = auth()->user();

        return $user instanceof User
            ? self::query()->visibleTo($user)->where($field ?? 'id', $value)->first()
            : null;
    }
}
