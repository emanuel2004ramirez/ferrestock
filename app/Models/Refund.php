<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Refund extends ModelBase
{
    protected $table = 'refunds';

    protected $fillable = ['cash_shift_id', 'payment_id', 'sales_return_id', 'cancellation_id', 'amount'];

    protected const IMMUTABLE = true;

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'payment_id')->withTrashed();
    }

    public function salesReturn(): BelongsTo
    {
        return $this->belongsTo(SalesReturn::class, 'sales_return_id')->withTrashed();
    }

    public function cancellation(): BelongsTo
    {
        return $this->belongsTo(Cancellation::class, 'cancellation_id')->withTrashed();
    }
}
