<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReceiptLine extends ModelBase
{
    protected $table = 'receipt_lines';

    protected $fillable = ['receipt_id', 'purchase_line_id', 'quantity', 'unit_cost'];

    protected const IMMUTABLE = true;

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'unit_cost' => 'decimal:2'];
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Receipt::class, 'receipt_id')->withTrashed();
    }

    public function purchaseLine(): BelongsTo
    {
        return $this->belongsTo(PurchaseLine::class, 'purchase_line_id')->withTrashed();
    }
}
