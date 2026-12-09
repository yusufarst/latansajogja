<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A TB, BK or SO record (BR-101; docs/03 §3.9). Company-owned: it binds only inside the user's company scope
 * (out of scope = 404). Posted records keep their content (trigger `stock_records_freeze`); a receipt or an issue
 * is cancelled with a reason, a count never after posting.
 *
 * @property Carbon $record_date
 * @property Carbon|null $posted_at
 */
class StockRecord extends Model
{
    public const TYPE_CODES = ['receipt' => 'TB', 'issue' => 'BK', 'count' => 'SO'];

    public const TYPE_LABELS = ['receipt' => 'Penerimaan', 'issue' => 'Pengeluaran', 'count' => 'Hitung stok'];

    public const STATUS_LABELS = ['draft' => 'Sedang dihitung', 'posted' => 'Tercatat', 'cancelled' => 'Dibatalkan'];

    public const SOURCE_LABELS = ['purchase' => 'Dari pembelian', 'opening' => 'Stok awal', 'no_po' => 'Tanpa PO'];

    public const SCOPE_LABELS = ['all' => 'Semua barang', 'selected' => 'Barang terpilih'];

    public const REASON_LABELS = [
        'project' => 'Untuk proyek',
        'own_use' => 'Dipakai sendiri',
        'damaged' => 'Rusak',
        'lost' => 'Hilang',
        'sample' => 'Sampel',
        'other' => 'Lainnya',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'record_date' => 'date:Y-m-d',
            'posted_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'sequence' => 'integer',
            'version' => 'integer',
        ];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<Purchase, $this> */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, $this> */
    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** @return HasMany<StockRecordLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(StockRecordLine::class)->orderBy('position')->orderBy('id');
    }

    public function typeLabel(): string
    {
        return self::TYPE_LABELS[$this->type] ?? $this->type;
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    /** @param  Builder<self>  $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->whereIn('stock_records.company_id', $user->companyIds());
    }

    public function resolveRouteBinding($value, $field = null): ?self
    {
        $user = auth()->user();

        return $user instanceof User
            ? self::query()->visibleTo($user)->where($field ?? 'id', $value)->first()
            : null;
    }
}
