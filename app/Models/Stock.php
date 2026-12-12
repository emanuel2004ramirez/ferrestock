<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Stock extends ModelBase
{
    protected $table = 'stocks';

    protected $fillable = ['product_id', 'location_id', 'physical', 'reserved', 'damaged', 'minimum'];

    protected function casts(): array
    {
        return ['physical' => 'decimal:4', 'reserved' => 'decimal:4', 'damaged' => 'decimal:4', 'minimum' => 'decimal:4'];
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(BinAllocation::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id')->withTrashed();
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id')->withTrashed();
    }
}
