<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sale extends ModelBase
{
    protected $table = 'sales';

    protected $fillable = ['customer_id', 'quote_id', 'status', 'confirmed_at', 'total', 'reason'];

    protected const DELETABLE = true;

    protected function casts(): array
    {
        return ['total' => 'decimal:2', 'confirmed_at' => 'immutable_datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id')->withTrashed();
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class, 'quote_id')->withTrashed();
    }

    public function saleLines(): HasMany
    {
        return $this->hasMany(SaleLine::class, 'sale_id');
    }

    public function dispatches(): HasMany
    {
        return $this->hasMany(Dispatch::class, 'sale_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'sale_id');
    }

    public function cancellations(): HasMany
    {
        return $this->hasMany(Cancellation::class, 'sale_id');
    }
}
