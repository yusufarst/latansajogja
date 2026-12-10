<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A single-use download link of a package (docs/10 §7): 10 minutes, bound to the owner's session. */
class BackupDownload extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
