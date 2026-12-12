<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Movement extends ModelBase
{
    protected $table = 'movements';

    protected $fillable = ['product_id', 'location_id', 'origin_type', 'origin_id', 'kind', 'quantity', 'physical_delta', 'reserved_delta', 'damaged_delta'];

    protected const IMMUTABLE = true;

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'physical_delta' => 'decimal:4', 'reserved_delta' => 'decimal:4', 'damaged_delta' => 'decimal:4'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id')->withTrashed();
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id')->withTrashed();
    }

    public function origin(): MorphTo
    {
        return $this->morphTo()->withTrashed();
    }
}
