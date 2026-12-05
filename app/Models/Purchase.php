<?php

namespace App\Models;

use App\Enums\TaxMode;
use App\Models\Concerns\HasVersion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A purchase from one supplier for one company, optionally for one of its projects (BR-80; docs/03 §3.8).
 * Company-owned: it binds only inside the user's company scope (out of scope = 404). Totals are computed from its
 * lines under the company tax version of the order date and stored with every save.
 *
 * @property TaxMode $tax_mode
 * @property Carbon $order_date
 * @property Carbon|null $requested_delivery_date
 */
class Purchase extends Model
{
    use HasVersion;

    public const STATUS_LABELS = [
        'draft' => 'Draf',
        'ordered' => 'Dipesan',
        'partially_received' => 'Diterima sebagian',
        'received' => 'Diterima',
        'cancelled' => 'Batal',
    ];

    public const PO_TITLES = ['Purchase Order', 'Surat Pesanan'];

    protected $guarded = ['id', 'version', 'updated_by', 'created_by', 'client_uuid', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return [
            'tax_mode' => TaxMode::class,
            'order_date' => 'date:Y-m-d',
            'requested_delivery_date' => 'date:Y-m-d',
            'cancelled_at' => 'datetime',
            'subtotal' => 'integer',
            'dpp' => 'integer',
            'ppn' => 'integer',
            'total' => 'integer',
            'version' => 'integer',
        ];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<User, $this> */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** @return HasMany<PurchaseLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseLine::class)->orderBy('position')->orderBy('id');
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    /** Lines may change while nothing is received (A-PUR-02): a posted receipt moves the purchase past *Dipesan*. */
    public function linesEditable(): bool
    {
        return in_array($this->status, ['draft', 'ordered'], true);
    }

    /** @param  Builder<self>  $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->whereIn('purchases.company_id', $user->companyIds());
    }

    public function resolveRouteBinding($value, $field = null): ?self
    {
        $user = auth()->user();

        return $user instanceof User
            ? self::query()->visibleTo($user)->where($field ?? 'id', $value)->first()
            : null;
    }
}
