<?php

namespace App\Models;

use App\Domain\Money\TaxSettings;
use App\Models\Concerns\HasVersion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * An issuing company (docs/03-DATABASE.md §3.2). The company itself is resolved inside the user's scope (SC-04).
 *
 * @property int $id
 * @property string $legal_name
 * @property string $code
 * @property bool $is_active
 * @property list<string> $image_types
 * @property int $version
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

    /** Effective date of the first tax version: before it, a company has no PPN (non-PKP until set, A-CO-01). */
    public const FIRST_TAX_DATE = '2000-01-01';

    /** PostgreSQL `text[]`: document types whose finals may print signature and stamp images (BR-38). */
    protected function imageTypes(): Attribute
    {
        return PgTextArray::attribute();
    }

    /** @return HasMany<CompanyBankAccount, $this> */
    public function bankAccounts(): HasMany
    {
        return $this->hasMany(CompanyBankAccount::class);
    }

    /** @return HasMany<CompanySignatory, $this> */
    public function signatories(): HasMany
    {
        return $this->hasMany(CompanySignatory::class);
    }

    /** @return HasMany<CompanyTaxSetting, $this> */
    public function taxSettings(): HasMany
    {
        return $this->hasMany(CompanyTaxSetting::class);
    }

    /** @return HasMany<Attachment, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(Attachment::class)->whereNull('project_id');
    }

    /** The tax version effective on a document date (BR-23). */
    public function taxSettingOn(string $date): ?CompanyTaxSetting
    {
        return $this->taxSettings()->where('effective_from', '<=', $date)->orderByDesc('effective_from')->first();
    }

    public function taxOn(string $date): TaxSettings
    {
        $setting = $this->taxSettingOn($date);

        return $setting ? TaxSettings::fromModel($setting) : TaxSettings::nonPkp();
    }

    /** BR-34: the code is permanent once the company has a project, a final document, a posted stock record, a return or an opening receivable (the trigger agrees). */
    public function codeLocked(): bool
    {
        foreach ([
            'projects' => 'company_id = ?',
            'documents' => "company_id = ? and status <> 'draft'",
            'stock_records' => "company_id = ? and status <> 'draft'",
            'delivery_returns' => 'company_id = ?',
            'opening_receivables' => 'company_id = ?',
        ] as $table => $where) {
            $exists = DB::selectOne('select to_regclass(?) as t', ["public.{$table}"])->t !== null;
            if ($exists && DB::selectOne("select exists (select 1 from {$table} where {$where}) as used", [$this->id])->used) {
                return true;
            }
        }

        return false;
    }

    /** The next free code of the series C001, C002, … never held by any company (BR-34); only a suggestion, the owner can type another. */
    public static function nextFreeCode(): string
    {
        $taken = self::query()->pluck('code')->merge(DB::table('company_codes_used')->pluck('code'))->flip();
        for ($i = 1; $i < 1000; $i++) {
            $code = sprintf('C%03d', $i);
            if (! $taken->has($code)) {
                return $code;
            }
        }

        return sprintf('C%04d', $i);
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
