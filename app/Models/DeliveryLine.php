<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a delivery (BR-51, BR-53): a project item, a quantity with up to 3 decimals, its source (*Dari stok* or
 * *Langsung dari pemasok*) and an optional printed serial-number note (IS-22). Lines change only while the delivery is
 * a draft.
 */
class DeliveryLine extends Model
{
    protected $guarded = ['id', 'delivery_id', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'position' => 'integer'];
    }

    /** @return BelongsTo<Delivery, $this> */
    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class);
    }

    /** @return BelongsTo<ProjectItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(ProjectItem::class, 'project_item_id');
    }
}
