<?php

namespace App\Models;

use App\Enums\Capability;
use App\Enums\Role;
use App\Models\Concerns\HasVersion;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * A person with an individual account (contracts/permissions.json).
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $password
 * @property Role $role
 * @property bool $is_active
 * @property bool $must_change_password
 * @property bool $can_purchases
 * @property bool $can_profit
 * @property bool $can_import
 * @property bool $can_reports
 * @property bool $can_stock_adjust
 * @property int|null $company_filter_id
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property Carbon|null $last_sign_in_at
 * @property int $version
 */
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasVersion, TwoFactorAuthenticatable;

    protected $fillable = [
        'name', 'email', 'password', 'role', 'is_active', 'must_change_password',
        'can_purchases', 'can_profit', 'can_import', 'can_reports', 'can_stock_adjust', 'company_filter_id',
    ];

    /** @var list<int>|null Company IDs in scope, resolved once per request (SC-05: re-read on the next request). */
    private ?array $scopeCache = null;

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => Role::class,
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'can_purchases' => 'boolean',
            'can_profit' => 'boolean',
            'can_import' => 'boolean',
            'can_reports' => 'boolean',
            'can_stock_adjust' => 'boolean',
            'two_factor_confirmed_at' => 'datetime',
            'last_sign_in_at' => 'datetime',
        ];
    }

    /** @return BelongsToMany<Company, $this> */
    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class)->withPivot('created_at');
    }

    public function isOwner(): bool
    {
        return $this->role === Role::Owner;
    }

    /** @return list<Capability> All 16 for the owner; the admin base plus enabled toggles otherwise. */
    public function capabilities(): array
    {
        if ($this->isOwner()) {
            return Capability::cases();
        }
        $caps = Capability::ADMIN_BASE;
        foreach (Capability::TOGGLES as $column => $capability) {
            if ($this->{$column}) {
                $caps[] = $capability;
            }
        }

        return $caps;
    }

    public function hasCapability(Capability $capability): bool
    {
        return in_array($capability, $this->capabilities(), true);
    }

    /**
     * @return list<int> The owner: every company; an admin: every granted company. A deactivated company stays in scope so its
     *                   existing projects continue normally (BR-05, JOGJA-DEF-011); starting a new project there is refused where it is created.
     */
    public function companyIds(): array
    {
        return $this->scopeCache ??= $this->isOwner()
            ? Company::query()->orderBy('id')->pluck('id')->all()
            : $this->companies()->orderBy('companies.id')->pluck('companies.id')->all();
    }

    public function forgetScope(): void
    {
        $this->scopeCache = null;
    }

    public function hasConfirmedTwoFactor(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }
}
