<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Quote extends ModelBase
{
    protected $table = 'quotes';

    protected $fillable = ['customer_id', 'status', 'valid_until', 'total'];

    protected const DELETABLE = true;

    protected function casts(): array
    {
        return ['valid_until' => 'immutable_datetime', 'total' => 'decimal:2'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id')->withTrashed();
    }

    public function quoteLines(): HasMany
    {
        return $this->hasMany(QuoteLine::class, 'quote_id');
    }

    public function sale(): HasOne
    {
        return $this->hasOne(Sale::class, 'quote_id');
    }
}
