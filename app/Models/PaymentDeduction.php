<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One deduction the client made from a payment (BR-72); written with the payment, never changed. */
class PaymentDeduction extends Model
{
    public $timestamps = false;

    protected $guarded = ['id', 'payment_id'];

    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }

    public function label(): string
    {
        return Payment::DEDUCTION_LABELS[$this->type] ?? $this->type;
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
