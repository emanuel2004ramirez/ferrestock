<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class CancellationLine extends ModelBase
{
    protected $table = 'cancellation_lines';

    protected $fillable = ['cancellation_id', 'reservation_id', 'quantity'];

    protected const IMMUTABLE = true;

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4'];
    }

    public function cancellation(): BelongsTo
    {
        return $this->belongsTo(Cancellation::class, 'cancellation_id')->withTrashed();
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class, 'reservation_id')->withTrashed();
    }

    public function movements(): MorphMany
    {
        return $this->morphMany(Movement::class, 'origin');
    }
}
