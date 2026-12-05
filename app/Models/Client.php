<?php

namespace App\Models;

use App\Models\Concerns\HasVersion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A client shared by all companies (A-MD-01…A-MD-04). */
class Client extends Model
{
    use HasFactory, HasVersion;

    public const KINDS = [
        'instansi' => 'Instansi', 'sekolah' => 'Sekolah', 'universitas' => 'Universitas',
        'perusahaan' => 'Perusahaan', 'perorangan' => 'Perorangan', 'lainnya' => 'Lainnya',
    ];

    protected $guarded = ['id', 'version', 'updated_by', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'default_pack' => 'array', 'version' => 'integer'];
    }

    /** @return HasMany<ClientUnit, $this> */
    public function units(): HasMany
    {
        return $this->hasMany(ClientUnit::class);
    }

    /** @return HasMany<ClientContact, $this> */
    public function contacts(): HasMany
    {
        return $this->hasMany(ClientContact::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
