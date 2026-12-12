<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BinAllocation extends ModelBase
{
    use HasFactory;

    protected $fillable = ['stock_id', 'storage_bin_id', 'quantity'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4'];
    }

    public function stock(): BelongsTo
    {
        return $this->belongsTo(Stock::class);
    }

    public function storageBin(): BelongsTo
    {
        return $this->belongsTo(StorageBin::class);
    }
}
