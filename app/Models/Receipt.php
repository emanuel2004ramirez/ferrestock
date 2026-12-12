<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Receipt extends ModelBase
{
    protected $table = 'receipts';

    protected $fillable = ['purchase_id', 'provider_id', 'location_id', 'received_at'];

    protected const IMMUTABLE = true;

    protected function casts(): array
    {
        return ['received_at' => 'immutable_datetime'];
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class, 'purchase_id')->withTrashed();
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class, 'provider_id')->withTrashed();
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id')->withTrashed();
    }

    public function receiptLines(): HasMany
    {
        return $this->hasMany(ReceiptLine::class, 'receipt_id');
    }

    public function receiptReversal(): HasOne
    {
        return $this->hasOne(ReceiptReversal::class, 'receipt_id');
    }

    public function movements(): MorphMany
    {
        return $this->morphMany(Movement::class, 'origin');
    }
}
