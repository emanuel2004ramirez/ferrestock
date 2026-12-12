<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TransferReceipt extends ModelBase
{
    protected $table = 'transfer_receipts';

    protected $fillable = ['transfer_id', 'location_id', 'kind', 'reason'];

    protected const IMMUTABLE = true;

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(Transfer::class, 'transfer_id')->withTrashed();
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id')->withTrashed();
    }

    public function transferReceiptLines(): HasMany
    {
        return $this->hasMany(TransferReceiptLine::class, 'transfer_receipt_id');
    }
}
