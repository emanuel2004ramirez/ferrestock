<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesReturn extends ModelBase
{
    protected $table = 'sales_returns';

    protected $fillable = ['delivery_id', 'location_id', 'reason'];

    protected const IMMUTABLE = true;

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class, 'delivery_id')->withTrashed();
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id')->withTrashed();
    }

    public function salesReturnLines(): HasMany
    {
        return $this->hasMany(SalesReturnLine::class, 'sales_return_id');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class, 'sales_return_id');
    }
}
