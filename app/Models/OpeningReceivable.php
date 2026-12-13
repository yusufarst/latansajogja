<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An opening receivable (*Piutang awal*, docs/03-DATABASE.md §3.7; BR-76–BR-79): the balance a client still owed on its
 * effective date for a sale made before this app. It is never an invoice, a document or a sale: it has an internal number
 * `PA-{company}-{year}-{seq}`, no LJ number and no tax figures. It is a fact, never edited, only voided with a reason (a
 * trigger allows nothing else). Company-owned: out of scope = 404.
 *
 * @property int $id
 * @property int $company_id
 * @property int $client_id
 * @property int|null $project_id
 * @property string $number
 * @property string|null $legacy_reference
 * @property Carbon $effective_date
 * @property int $amount
 * @property Carbon|null $due_date
 * @property string|null $notes
 * @property string $status
 * @property string|null $void_reason
 * @property Carbon|null $voided_at
 * @property int|null $voided_by
 * @property string $client_uuid
 * @property int|null $created_by
 */
class OpeningReceivable extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id', 'company_id', 'client_id', 'project_id', 'number', 'client_uuid', 'created_by', 'created_at'];

    protected function casts(): array
    {
        return [
            'effective_date' => 'date:Y-m-d',
            'due_date' => 'date:Y-m-d',
            'amount' => 'integer',
            'voided_at' => 'datetime',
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

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return HasMany<OpeningReceivableCollection, $this> */
    public function collections(): HasMany
    {
        return $this->hasMany(OpeningReceivableCollection::class)->orderBy('received_date')->orderBy('id');
    }

    /** @param  Builder<self>  $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->whereIn('opening_receivables.company_id', $user->companyIds());
    }

    public function resolveRouteBinding($value, $field = null): ?self
    {
        $user = auth()->user();

        return $user instanceof User
            ? self::query()->visibleTo($user)->where($field ?? 'id', $value)->first()
            : null;
    }
}
