<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class TransferReceiptLine extends ModelBase
{
    protected $table = 'transfer_receipt_lines';

    protected $fillable = ['transfer_receipt_id', 'transfer_line_id', 'quantity'];

    protected const IMMUTABLE = true;

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4'];
    }

    public function transferReceipt(): BelongsTo
    {
        return $this->belongsTo(TransferReceipt::class, 'transfer_receipt_id')->withTrashed();
    }

    public function transferLine(): BelongsTo
    {
        return $this->belongsTo(TransferLine::class, 'transfer_line_id')->withTrashed();
    }

    public function movements(): MorphMany
    {
        return $this->morphMany(Movement::class, 'origin');
    }
}
