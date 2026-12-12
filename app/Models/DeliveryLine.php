<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class DeliveryLine extends ModelBase
{
    public function salesReturnLines(): HasMany
    {
        return $this->hasMany(SalesReturnLine::class, 'delivery_line_id');
    }

    protected $table = 'delivery_lines';

    protected $fillable = ['delivery_id', 'dispatch_line_id', 'quantity'];

    protected const IMMUTABLE = true;

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4'];
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class, 'delivery_id')->withTrashed();
    }

    public function dispatchLine(): BelongsTo
    {
        return $this->belongsTo(DispatchLine::class, 'dispatch_line_id')->withTrashed();
    }

    public function movements(): MorphMany
    {
        return $this->morphMany(Movement::class, 'origin');
    }
}
