<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class SalesReturnLine extends ModelBase
{
    protected $table = 'sales_return_lines';

    protected $fillable = ['sales_return_id', 'delivery_line_id', 'quantity', 'condition'];

    protected const IMMUTABLE = true;

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4'];
    }

    public function salesReturn(): BelongsTo
    {
        return $this->belongsTo(SalesReturn::class, 'sales_return_id')->withTrashed();
    }

    public function deliveryLine(): BelongsTo
    {
        return $this->belongsTo(DeliveryLine::class, 'delivery_line_id')->withTrashed();
    }

    public function movements(): MorphMany
    {
        return $this->morphMany(Movement::class, 'origin');
    }
}
