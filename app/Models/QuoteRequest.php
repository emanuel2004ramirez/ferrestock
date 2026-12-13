<?php

namespace App\Models;

use Database\Factories\QuoteRequestFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * No hereda ModelBase porque la crea un visitante sin sesión; la atención por el personal
 * sí queda en la auditoría.
 */
class QuoteRequest extends Model
{
    /** @use HasFactory<QuoteRequestFactory> */
    use HasFactory, SoftDeletes;

    /** @var array<string, string> */
    public const STATUSES = ['pending' => 'Pendiente', 'quoted' => 'Cotizada', 'dismissed' => 'Descartada'];

    protected $fillable = ['name', 'phone', 'note', 'items', 'total', 'status', 'quote_id', 'handled_by', 'handled_at'];

    protected function casts(): array
    {
        return ['items' => 'array', 'total' => 'decimal:2', 'handled_at' => 'immutable_datetime'];
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class)->withTrashed();
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
