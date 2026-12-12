<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Dispatch extends ModelBase
{
    /** Texto en español de cada estado del despacho, compartido por la cola y el ticket público. */
    public const STATUSES = [
        'pending' => 'Pendiente',
        'preparing' => 'En preparación',
        'ready' => 'Listo para entregar',
        'partial' => 'Entrega parcial',
        'delivered' => 'Entregado',
        'cancelled' => 'Cancelado',
    ];

    protected $table = 'dispatches';

    protected $hidden = ['public_id', 'qr_token_hash', 'qr_expires_at', 'qr_revoked_at'];

    protected $fillable = ['sale_id', 'location_id', 'reference', 'public_id', 'status', 'prepared_by', 'prepared_at', 'ready_at', 'queue_date', 'queue_number', 'closed_at', 'qr_token_hash', 'qr_expires_at', 'qr_revoked_at'];

    protected function casts(): array
    {
        return ['qr_expires_at' => 'immutable_datetime', 'qr_revoked_at' => 'immutable_datetime', 'closed_at' => 'immutable_datetime', 'queue_number' => 'integer', 'prepared_at' => 'immutable_datetime', 'ready_at' => 'immutable_datetime'];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sale_id')->withTrashed();
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id')->withTrashed();
    }

    public function preparedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function dispatchLines(): HasMany
    {
        return $this->hasMany(DispatchLine::class, 'dispatch_id');
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class, 'dispatch_id');
    }
}
