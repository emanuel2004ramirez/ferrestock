<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Purchase extends ModelBase
{
    protected $table = 'purchases';

    protected $fillable = ['provider_id', 'status', 'reason'];

    protected const DELETABLE = true;

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class, 'provider_id')->withTrashed();
    }

    public function purchaseLines(): HasMany
    {
        return $this->hasMany(PurchaseLine::class, 'purchase_id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(Receipt::class, 'purchase_id');
    }
}
