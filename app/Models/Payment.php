<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends ModelBase
{
    protected $table = 'payments';

    protected $fillable = ['cash_shift_id', 'sale_id', 'method', 'received', 'applied', 'change'];

    protected const IMMUTABLE = true;

    protected function casts(): array
    {
        return ['received' => 'decimal:2', 'applied' => 'decimal:2', 'change' => 'decimal:2'];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sale_id')->withTrashed();
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class, 'payment_id');
    }
}
