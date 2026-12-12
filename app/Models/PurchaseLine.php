<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseLine extends ModelBase
{
    protected $table = 'purchase_lines';

    protected $fillable = ['purchase_id', 'product_id', 'presentation_id', 'product_sku', 'product_name', 'description', 'unit_label', 'factor', 'quantity', 'base_quantity', 'unit_cost', 'received'];

    protected const DELETABLE = true;

    protected function casts(): array
    {
        return ['factor' => 'decimal:4', 'quantity' => 'decimal:4', 'base_quantity' => 'decimal:4', 'unit_cost' => 'decimal:2', 'received' => 'decimal:4'];
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class, 'purchase_id')->withTrashed();
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id')->withTrashed();
    }

    public function presentation(): BelongsTo
    {
        return $this->belongsTo(Presentation::class, 'presentation_id')->withTrashed();
    }

    public function receiptLines(): HasMany
    {
        return $this->hasMany(ReceiptLine::class, 'purchase_line_id');
    }
}
