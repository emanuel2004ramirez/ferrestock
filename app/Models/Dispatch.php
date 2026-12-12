<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Dispatch extends ModelBase
{
    protected $table = 'dispatches';

    protected $hidden = ['public_id'];

    protected $fillable = ['sale_id', 'location_id', 'reference', 'public_id', 'status', 'prepared_by', 'prepared_at', 'ready_at'];

    protected function casts(): array
    {
        return ['prepared_at' => 'immutable_datetime', 'ready_at' => 'immutable_datetime'];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sale_id')->withTrashed();
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id')->withTrashed();
    }

    public function preparedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function dispatchLines(): HasMany
    {
        return $this->hasMany(DispatchLine::class, 'dispatch_id');
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class, 'dispatch_id');
    }
}
