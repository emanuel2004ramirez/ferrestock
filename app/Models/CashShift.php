<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashShift extends ModelBase
{
    protected $table = 'cash_shifts';

    protected $fillable = ['location_id', 'register', 'opening_cash', 'expected_cash', 'counted_cash', 'difference', 'closed_at', 'closed_by'];

    protected function casts(): array
    {
        return [
            'opening_cash' => 'decimal:2',
            'expected_cash' => 'decimal:2',
            'counted_cash' => 'decimal:2',
            'difference' => 'decimal:2',
            'closed_at' => 'immutable_datetime',
        ];
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class)->withTrashed();
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
