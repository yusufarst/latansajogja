<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A scanned code of a product, stored exactly as scanned after trimming (BR-107). */
class ProductBarcode extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id', 'created_at'];

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
