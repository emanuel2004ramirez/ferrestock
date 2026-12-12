<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuoteLine extends ModelBase
{
    protected $table = 'quote_lines';

    protected $fillable = ['quote_id', 'product_id', 'presentation_id', 'product_sku', 'product_name', 'description', 'unit_label', 'factor', 'quantity', 'base_quantity', 'unit_price', 'discount', 'subtotal'];

    protected const DELETABLE = true;

    protected function casts(): array
    {
        return ['factor' => 'decimal:4', 'quantity' => 'decimal:4', 'base_quantity' => 'decimal:4', 'unit_price' => 'decimal:2', 'discount' => 'decimal:2', 'subtotal' => 'decimal:2'];
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class, 'quote_id')->withTrashed();
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id')->withTrashed();
    }

    public function presentation(): BelongsTo
    {
        return $this->belongsTo(Presentation::class, 'presentation_id')->withTrashed();
    }
}
