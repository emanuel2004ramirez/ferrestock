<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Adjustment extends ModelBase
{
    protected $table = 'adjustments';

    protected $fillable = ['product_id', 'location_id', 'kind', 'reason', 'quantity'];

    protected const IMMUTABLE = true;

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id')->withTrashed();
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id')->withTrashed();
    }

    public function movements(): MorphMany
    {
        return $this->morphMany(Movement::class, 'origin');
    }
}
