<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One package on the backups volume (docs/10 §8). `state` is `created` (generated) or `verified` (contents checked
 * before encryption, encrypted hash recorded); `copy_state` walks none → written → matched → confirmed and a state is
 * stored only after its check passed.
 */
class BackupPackage extends Model
{
    public const UPDATED_AT = null;

    public const KINDS = ['daily', 'weekly', 'monthly', 'manual', 'pre_migration', 'pre_recovery'];

    /** Indonesian kind names of docs/10 §6. */
    public const KIND_LABELS = [
        'daily' => 'Harian',
        'weekly' => 'Mingguan',
        'monthly' => 'Bulanan',
        'manual' => 'Manual',
        'pre_migration' => 'Sebelum migrasi',
        'pre_recovery' => 'Sebelum pemulihan',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'summary' => 'array',
            'size_bytes' => 'integer',
            'created_at' => 'datetime',
            'verified_at' => 'datetime',
            'copy_written_at' => 'datetime',
            'copy_matched_at' => 'datetime',
            'copy_confirmed_at' => 'datetime',
            'offsite_at' => 'datetime',
            'removed_at' => 'datetime',
        ];
    }

    public function isVerified(): bool
    {
        return $this->state === 'verified';
    }
}
