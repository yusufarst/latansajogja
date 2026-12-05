<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An uploaded file (docs/03 §3.6): company documents now, project uploads from S7.
 *
 * @property int $id
 * @property int $company_id
 * @property int|null $project_id
 * @property string $kind
 * @property string $original_name
 * @property string $path
 * @property string $mime
 * @property int $size_bytes
 * @property string $sha256
 */
class Attachment extends Model
{
    public const UPDATED_AT = null;

    public const COMPANY_KINDS = ['npwp' => 'NPWP', 'nib' => 'NIB', 'dokumen_perusahaan' => 'Dokumen perusahaan lain'];

    protected $guarded = ['id', 'created_at'];

    protected function casts(): array
    {
        return ['size_bytes' => 'integer', 'reference_date' => 'date:Y-m-d'];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** Company documents bind inside the user's company scope (SC-04). */
    public function resolveRouteBinding($value, $field = null): ?self
    {
        $user = auth()->user();

        return $user instanceof User
            ? self::query()->whereIn('company_id', $user->companyIds())->where($field ?? 'id', $value)->first()
            : null;
    }
}
