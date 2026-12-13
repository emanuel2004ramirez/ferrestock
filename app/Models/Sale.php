<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sale extends ModelBase
{
    /** Avance de la entrega. Es independiente del pago y se calcula desde las líneas. */
    public const FULFILLMENT = [
        'pending' => 'Pendiente de entrega',
        'partial' => 'Parcialmente entregada',
        'delivered' => 'Entregada',
        'cancelled' => 'Sin entregas',
    ];

    protected $table = 'sales';

    protected $fillable = ['customer_id', 'quote_id', 'status', 'confirmed_at', 'total', 'reason'];

    protected const DELETABLE = true;

    protected function casts(): array
    {
        return ['total' => 'decimal:2', 'confirmed_at' => 'immutable_datetime'];
    }

    public function fulfillment(): string
    {
        $pending = $this->saleLines->contains(fn (SaleLine $line) => bccomp(
            bcsub(bcsub((string) $line->base_quantity, (string) $line->delivered, 4), (string) $line->cancelled, 4), '0', 4) > 0);
        $delivered = $this->saleLines->contains(fn (SaleLine $line) => bccomp((string) $line->delivered, '0', 4) > 0);

        return match (true) {
            $pending && $delivered => 'partial',
            $pending => 'pending',
            $delivered => 'delivered',
            default => 'cancelled',
        };
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id')->withTrashed();
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class, 'quote_id')->withTrashed();
    }

    public function saleLines(): HasMany
    {
        return $this->hasMany(SaleLine::class, 'sale_id');
    }

    public function dispatches(): HasMany
    {
        return $this->hasMany(Dispatch::class, 'sale_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'sale_id');
    }

    public function cancellations(): HasMany
    {
        return $this->hasMany(Cancellation::class, 'sale_id');
    }
}
