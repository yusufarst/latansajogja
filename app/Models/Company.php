<?php

namespace App\Models;

use App\Models\Concerns\HasVersion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * An issuing company (docs/03-DATABASE.md §3.2). The company itself is resolved inside the user's scope (SC-04).
 *
 * @property int $id
 * @property string $legal_name
 * @property string $code
 * @property bool $is_active
 */
class Company extends Model
{
    use HasFactory, HasVersion;

    protected $guarded = ['id', 'version', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'stock_negative_allowed' => 'boolean',
            'due_days' => 'integer',
            'quotation_validity_days' => 'integer',
        ];
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('created_at');
    }

    /** @param  Builder<self>  $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->isOwner()) {
            $query->whereIn('companies.id', $user->companyIds());
        }
    }

    public function resolveRouteBinding($value, $field = null): ?self
    {
        $user = auth()->user();

        return $user instanceof User
            ? self::query()->visibleTo($user)->where($field ?? 'id', $value)->first()
            : null;
    }
}
