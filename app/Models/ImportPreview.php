<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The validated rows of one uploaded import file, kept for 30 minutes (docs/03-DATABASE.md §3.10, A-IMP-02). It belongs to
 * the user who uploaded the file; nobody else can see or apply it.
 *
 * @property string $token
 * @property int $user_id
 * @property string $kind
 * @property string $file_sha256
 * @property list<array<string, mixed>> $rows
 * @property array<string, mixed> $summary
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $applied_at
 */
class ImportPreview extends Model
{
    public const MINUTES = 30;

    protected $primaryKey = 'token';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'rows' => 'array',
            'summary' => 'array',
            'created_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'applied_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isExpired(): bool
    {
        return now()->greaterThanOrEqualTo($this->expires_at);
    }
}
