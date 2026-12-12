<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class ReceiptReversal extends ModelBase
{
    protected $table = 'receipt_reversals';

    protected $fillable = ['receipt_id', 'reason'];

    protected const IMMUTABLE = true;

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Receipt::class, 'receipt_id')->withTrashed();
    }

    public function movements(): MorphMany
    {
        return $this->morphMany(Movement::class, 'origin');
    }
}
