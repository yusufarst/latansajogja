<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $company_id
 * @property string $bank_name
 * @property string $account_number
 * @property string $account_holder
 * @property string|null $branch
 * @property bool $is_default
 * @property bool $is_active
 */
class CompanyBankAccount extends Model
{
    protected $guarded = ['id', 'company_id', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
