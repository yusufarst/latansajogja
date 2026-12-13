<?php

namespace App\Models;

use App\Domain\Purchases\ProjectCost;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An other cost of a project (docs/03-DATABASE.md §3.8 `project_costs`; BR-82): added and deleted (A-PUR-08, A-PUR-09),
 * counted in *Biaya* and *Uang keluar* (docs/01 §6). The project cost as a whole is {@see ProjectCost}.
 * Company-owned: out of scope = 404.
 *
 * @property int $id
 * @property int $company_id
 * @property int $project_id
 * @property Carbon $cost_date
 * @property string $category
 * @property string $description
 * @property int $amount
 * @property int|null $proof_attachment_id
 * @property string $client_uuid
 * @property int|null $created_by
 */
class ProjectCostEntry extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'project_costs';

    /** docs/03 §3.8, in the order of the form. */
    public const CATEGORY_LABELS = [
        'pengiriman' => 'Pengiriman',
        'perjalanan' => 'Perjalanan',
        'biaya_bank' => 'Biaya bank',
        'jasa_pihak_ketiga' => 'Jasa pihak ketiga',
        'lainnya' => 'Lainnya',
    ];

    protected $guarded = ['id', 'company_id', 'project_id', 'client_uuid', 'created_by', 'created_at'];

    protected function casts(): array
    {
        return [
            'cost_date' => 'date:Y-m-d',
            'amount' => 'integer',
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<Attachment, $this> */
    public function proof(): BelongsTo
    {
        return $this->belongsTo(Attachment::class, 'proof_attachment_id');
    }

    /** @param  Builder<self>  $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->whereIn('project_costs.company_id', $user->companyIds());
    }

    public function resolveRouteBinding($value, $field = null): ?self
    {
        $user = auth()->user();

        return $user instanceof User
            ? self::query()->visibleTo($user)->where($field ?? 'id', $value)->first()
            : null;
    }
}
