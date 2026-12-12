<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SaleLine extends ModelBase
{
    protected $table = 'sale_lines';

    protected $fillable = ['sale_id', 'product_id', 'presentation_id', 'product_sku', 'product_name', 'description', 'unit_label', 'factor', 'quantity', 'base_quantity', 'unit_price', 'discount', 'subtotal', 'delivered', 'cancelled'];

    protected const DELETABLE = true;

    protected function casts(): array
    {
        return ['factor' => 'decimal:4', 'quantity' => 'decimal:4', 'base_quantity' => 'decimal:4', 'unit_price' => 'decimal:2', 'discount' => 'decimal:2', 'subtotal' => 'decimal:2', 'delivered' => 'decimal:4', 'cancelled' => 'decimal:4'];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sale_id')->withTrashed();
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id')->withTrashed();
    }

    public function presentation(): BelongsTo
    {
        return $this->belongsTo(Presentation::class, 'presentation_id')->withTrashed();
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class, 'sale_line_id');
    }

    public function dispatchLines(): HasMany
    {
        return $this->hasMany(DispatchLine::class, 'sale_line_id');
    }
}
