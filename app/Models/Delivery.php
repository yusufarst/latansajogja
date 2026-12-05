<?php

namespace App\Models;

use App\Models\Concerns\HasVersion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A goods delivery (*Pengiriman*, with its Surat Jalan) or a service handover (*Serah terima*, no document) of one
 * project (BR-50–BR-53; docs/03 §3.5). Company-owned: it binds only inside the user's company scope (out of scope =
 * 404). After the draft its content is frozen by a trigger; only its status moves.
 *
 * @property Carbon $send_date
 * @property Carbon|null $received_date
 */
class Delivery extends Model
{
    use HasVersion;

    public const STATUS_LABELS = ['draft' => 'Draf', 'sent' => 'Dikirim', 'received' => 'Diterima', 'cancelled' => 'Batal'];

    public const SOURCE_LABELS = ['stock' => 'Dari stok', 'direct' => 'Langsung dari pemasok'];

    protected $guarded = ['id', 'company_id', 'project_id', 'version', 'updated_by', 'created_by', 'client_uuid', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return [
            'send_date' => 'date:Y-m-d',
            'received_date' => 'date:Y-m-d',
            'cancelled_at' => 'datetime',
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

    /** @return BelongsTo<User, $this> */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** @return BelongsTo<Attachment, $this> */
    public function receiptAttachment(): BelongsTo
    {
        return $this->belongsTo(Attachment::class, 'receipt_attachment_id');
    }

    /** @return HasMany<DeliveryLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(DeliveryLine::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<DeliveryReturn, $this> */
    public function returns(): HasMany
    {
        return $this->hasMany(DeliveryReturn::class)->orderBy('id');
    }

    public function isGoods(): bool
    {
        return $this->kind === 'goods';
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    /** The latest Surat Jalan version of this delivery (goods only). */
    public function document(): ?Document
    {
        return Document::query()->where('type', 'SJ')->where('source_type', 'delivery')->where('source_id', $this->id)
            ->orderByDesc('revision')->orderByDesc('id')->first();
    }

    /** The reference shown for a delivery: its Surat Jalan number, else its date (a draft or a handover). */
    public function reference(?Document $document = null): string
    {
        $document ??= $this->isGoods() ? $this->document() : null;

        return $document?->printedNumber() ?? $this->send_date->format('d-m-Y');
    }

    /** @param  Builder<self>  $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->whereIn('deliveries.company_id', $user->companyIds());
    }

    public function resolveRouteBinding($value, $field = null): ?self
    {
        $user = auth()->user();

        return $user instanceof User
            ? self::query()->visibleTo($user)->where($field ?? 'id', $value)->first()
            : null;
    }
}
