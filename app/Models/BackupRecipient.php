<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An age public recipient of the packages (docs/10 §8.1). The private key never exists on the server. */
class BackupRecipient extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'retired_at' => 'datetime'];
    }

    public static function active(): ?self
    {
        return static::query()->whereNull('retired_at')->first();
    }

    /** XXXX-XXXX-XXXX-XXXX: the first 16 hex characters of the SHA-256 of the recipient, upper case. */
    public static function fingerprintOf(string $recipient): string
    {
        return implode('-', str_split(strtoupper(substr(hash('sha256', $recipient), 0, 16)), 4));
    }

    public static function isWellFormed(string $recipient): bool
    {
        return preg_match('/^age1[qpzry9x8gf2tvdw0s3jn54khce6mua7l]{58}$/', $recipient) === 1;
    }
}
