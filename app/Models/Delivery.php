<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Delivery extends ModelBase
{
    protected $table = 'deliveries';

    protected $fillable = ['dispatch_id', 'delivered_at'];

    protected const IMMUTABLE = true;

    protected function casts(): array
    {
        return ['delivered_at' => 'immutable_datetime'];
    }

    public function dispatch(): BelongsTo
    {
        return $this->belongsTo(Dispatch::class, 'dispatch_id')->withTrashed();
    }

    public function deliveryLines(): HasMany
    {
        return $this->hasMany(DeliveryLine::class, 'delivery_id');
    }

    public function salesReturns(): HasMany
    {
        return $this->hasMany(SalesReturn::class, 'delivery_id');
    }
}
