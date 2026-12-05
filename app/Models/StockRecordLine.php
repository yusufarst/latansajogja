<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of a stock record (docs/03 §3.9); it never changes once its record is posted. */
class StockRecordLine extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'unit_cost' => 'integer',
            'cost_incomplete' => 'boolean',
            'counted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<StockRecord, $this> */
    public function record(): BelongsTo
    {
        return $this->belongsTo(StockRecord::class, 'stock_record_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<PurchaseLine, $this> */
    public function purchaseLine(): BelongsTo
    {
        return $this->belongsTo(PurchaseLine::class);
    }
}
