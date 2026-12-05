<?php

namespace App\Models;

use App\Enums\ProjectStatus;
use App\Enums\TaxMode;
use App\Models\Concerns\HasVersion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A project of one company for one client (BR-10). Company-owned: it binds only inside the user's company scope
 * (SC-04), so a project of another company is a 404.
 *
 * @property ProjectStatus $status
 * @property TaxMode $tax_mode
 * @property Carbon|null $client_order_date
 */
class Project extends Model
{
    use HasFactory, HasVersion;

    /** BR-13 client order kinds; `penawaran_disetujui` is recorded from a final Penawaran (S6). */
    public const ORDER_KINDS = [
        'spk' => 'SPK',
        'surat_pesanan' => 'Surat Pesanan',
        'pesanan_siplah' => 'Pesanan SIPLAH',
        'po_klien' => 'PO klien',
        'kontrak' => 'Kontrak',
        'penawaran_disetujui' => 'Penawaran disetujui',
    ];

    public const CHANNELS = ['reguler' => 'Reguler', 'siplah' => 'SIPLAH'];

    protected $guarded = ['id', 'company_id', 'number', 'version', 'updated_by', 'created_by', 'client_uuid', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return [
            'status' => ProjectStatus::class,
            'tax_mode' => TaxMode::class,
            'client_order_date' => 'date:Y-m-d',
            'order_recorded_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'facts' => 'array',
            'pack' => 'array',
            'version' => 'integer',
        ];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return BelongsTo<ClientUnit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(ClientUnit::class, 'client_unit_id');
    }

    /** @return BelongsTo<ClientContact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(ClientContact::class, 'client_contact_id');
    }

    /** @return HasMany<ProjectItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(ProjectItem::class)->orderBy('position')->orderBy('id');
    }

    /** @return BelongsTo<User, $this> */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function hasClientOrder(): bool
    {
        return $this->order_recorded_at !== null;
    }

    /** @param  Builder<self>  $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->whereIn('projects.company_id', $user->companyIds());
    }

    public function resolveRouteBinding($value, $field = null): ?self
    {
        $user = auth()->user();

        return $user instanceof User
            ? self::query()->visibleTo($user)->where($field ?? 'id', $value)->first()
            : null;
    }
}
