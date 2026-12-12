<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Reservation extends ModelBase
{
    protected $table = 'reservations';

    protected $fillable = ['sale_line_id', 'product_id', 'location_id', 'quantity', 'consumed', 'released'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'consumed' => 'decimal:4', 'released' => 'decimal:4'];
    }

    public function saleLine(): BelongsTo
    {
        return $this->belongsTo(SaleLine::class, 'sale_line_id')->withTrashed();
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id')->withTrashed();
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id')->withTrashed();
    }

    public function dispatchLine(): HasOne
    {
        return $this->hasOne(DispatchLine::class, 'reservation_id');
    }

    public function cancellationLines(): HasMany
    {
        return $this->hasMany(CancellationLine::class, 'reservation_id');
    }

    public function movements(): MorphMany
    {
        return $this->morphMany(Movement::class, 'origin');
    }
}
