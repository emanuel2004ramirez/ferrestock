<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Transfer extends ModelBase
{
    protected $table = 'transfers';

    public const STATUSES = [
        'requested' => 'Solicitado',
        'preparing' => 'En preparación',
        'dispatched' => 'En tránsito',
        'partial' => 'Recepción parcial',
        'received' => 'Recibido',
        'closed_with_difference' => 'Cerrado con diferencia',
        'cancelled' => 'Cancelado',
    ];

    protected $fillable = ['origin_id', 'destination_id', 'status'];

    public function origin(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'origin_id')->withTrashed();
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'destination_id')->withTrashed();
    }

    public function transferLines(): HasMany
    {
        return $this->hasMany(TransferLine::class, 'transfer_id');
    }

    public function transferReceipts(): HasMany
    {
        return $this->hasMany(TransferReceipt::class, 'transfer_id');
    }
}
