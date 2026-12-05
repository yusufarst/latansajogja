<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One tax-settings version (BR-20); append-only, a change is a newer version (database trigger).
 *
 * @property int $id
 * @property int $company_id
 * @property Carbon $effective_from
 * @property bool $is_pkp
 * @property string $ppn_rate
 * @property int $dpp_numerator
 * @property int $dpp_denominator
 * @property string $rounding
 */
class CompanyTaxSetting extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id', 'created_at'];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date:Y-m-d',
            'is_pkp' => 'boolean',
            'ppn_rate' => 'decimal:2',
            'dpp_numerator' => 'integer',
            'dpp_denominator' => 'integer',
        ];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
