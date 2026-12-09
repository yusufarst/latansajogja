<?php

namespace App\Models;

use App\Enums\TaxMode;
use App\Models\Concerns\HasVersion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An invoice of one project (docs/03-DATABASE.md §3.7; BR-60–BR-65). Company-owned: it binds only inside the user's
 * company scope (out of scope = 404). A draft keeps the figures of its last save, a final one is frozen by a trigger
 * (its totals change only through a finalized revision) and a void one never changes.
 *
 * @property int $id
 * @property int $company_id
 * @property int $project_id
 * @property string $kind
 * @property string $layout
 * @property int|null $termin_no
 * @property string|null $termin_percent
 * @property int|null $termin_amount
 * @property string $status
 * @property int|null $bank_account_id
 * @property TaxMode $tax_mode
 * @property int $subtotal
 * @property int|null $dpp
 * @property int $ppn
 * @property int $total
 * @property Carbon|null $billed_date
 * @property Carbon|null $due_date
 * @property int $version
 */
class Invoice extends Model
{
    use HasVersion;

    public const KIND_LABELS = ['full' => 'Penuh', 'termin' => 'Termin', 'per_delivery' => 'Per pengiriman'];

    public const LAYOUT_LABELS = ['invoice' => 'Invoice', 'nota' => 'Nota'];

    protected $guarded = ['id', 'company_id', 'project_id', 'version', 'updated_by', 'created_by', 'client_uuid', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return [
            'tax_mode' => TaxMode::class,
            'termin_no' => 'integer',
            'termin_percent' => 'string',
            'termin_amount' => 'integer',
            'subtotal' => 'integer',
            'dpp' => 'integer',
            'ppn' => 'integer',
            'total' => 'integer',
            'billed_date' => 'date:Y-m-d',
            'due_date' => 'date:Y-m-d',
            'version' => 'integer',
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<CompanyBankAccount, $this> */
    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(CompanyBankAccount::class, 'bank_account_id');
    }

    /** @return BelongsTo<User, $this> */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** @return HasMany<InvoiceLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('received_date')->orderBy('id');
    }

    /** @return BelongsToMany<Delivery, $this> */
    public function deliveries(): BelongsToMany
    {
        return $this->belongsToMany(Delivery::class, 'invoice_deliveries');
    }

    /** `Penuh`, `Termin 2` or `Per pengiriman`. */
    public function label(): string
    {
        return $this->kind === 'termin' ? 'Termin '.$this->termin_no : self::KIND_LABELS[$this->kind];
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    /** BR-63: the billing state of a final invoice. */
    public function billingLabel(): string
    {
        return match (true) {
            $this->status === 'draft' => 'Draf',
            $this->status === 'void' => 'Batal',
            $this->billed_date === null => 'Belum ditagihkan',
            default => 'Ditagihkan',
        };
    }

    /** @param  Builder<self>  $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->whereIn('invoices.company_id', $user->companyIds());
    }

    public function resolveRouteBinding($value, $field = null): ?self
    {
        $user = auth()->user();

        return $user instanceof User
            ? self::query()->visibleTo($user)->where($field ?? 'id', $value)->first()
            : null;
    }
}
