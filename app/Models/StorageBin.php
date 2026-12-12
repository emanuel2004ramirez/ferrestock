<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StorageBin extends ModelBase
{
    use HasFactory;

    protected $fillable = ['location_id', 'code', 'aisle', 'shelf', 'level', 'position'];

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class)->withTrashed();
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(BinAllocation::class);
    }
}
