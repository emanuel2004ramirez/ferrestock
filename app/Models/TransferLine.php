<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class TransferLine extends ModelBase
{
    protected $table = 'transfer_lines';

    protected $fillable = ['transfer_id', 'product_id', 'quantity', 'shipped', 'received', 'resolved'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'shipped' => 'decimal:4', 'received' => 'decimal:4', 'resolved' => 'decimal:4'];
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(Transfer::class, 'transfer_id')->withTrashed();
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id')->withTrashed();
    }

    public function transferReceiptLines(): HasMany
    {
        return $this->hasMany(TransferReceiptLine::class, 'transfer_line_id');
    }

    public function movements(): MorphMany
    {
        return $this->morphMany(Movement::class, 'origin');
    }
}
