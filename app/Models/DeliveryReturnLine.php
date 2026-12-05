<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One returned quantity of a delivery line (BR-54). Lines never change once the return exists (trigger). */
class DeliveryReturnLine extends Model
{
    public $timestamps = false;

    protected $guarded = ['id', 'delivery_return_id'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3'];
    }

    /** @return BelongsTo<DeliveryReturn, $this> */
    public function deliveryReturn(): BelongsTo
    {
        return $this->belongsTo(DeliveryReturn::class);
    }

    /** @return BelongsTo<DeliveryLine, $this> */
    public function deliveryLine(): BelongsTo
    {
        return $this->belongsTo(DeliveryLine::class);
    }
}
