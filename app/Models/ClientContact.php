<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A person at a client: PIC, PPK, bendahara, penerima or pemeriksa (A-MD-03). */
class ClientContact extends Model
{
    public const ROLES = ['pic' => 'PIC', 'ppk' => 'PPK', 'bendahara' => 'Bendahara', 'penerima' => 'Penerima', 'pemeriksa' => 'Pemeriksa'];

    protected $guarded = ['id', 'client_id', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** PostgreSQL `text[]` of role tags. */
    protected function roles(): Attribute
    {
        return PgTextArray::attribute();
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return BelongsTo<ClientUnit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(ClientUnit::class, 'client_unit_id');
    }
}
