<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cancellation extends ModelBase
{
    protected $table = 'cancellations';

    protected $fillable = ['sale_id', 'reason'];

    protected const IMMUTABLE = true;

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sale_id')->withTrashed();
    }

    public function cancellationLines(): HasMany
    {
        return $this->hasMany(CancellationLine::class, 'cancellation_id');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class, 'cancellation_id');
    }
}
