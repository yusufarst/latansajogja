<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $company_id
 * @property string $name
 * @property string $position
 * @property list<string> $default_for_types
 * @property string|null $signature_sha256
 * @property bool $is_default
 * @property bool $is_active
 */
class CompanySignatory extends Model
{
    protected $guarded = ['id', 'company_id', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'is_active' => 'boolean'];
    }

    /** PostgreSQL `text[]` as a PHP list. */
    protected function defaultForTypes(): Attribute
    {
        return PgTextArray::attribute();
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
