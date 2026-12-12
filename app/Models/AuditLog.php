<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array', 'fields' => 'array', 'metadata' => 'array', 'occurred_at' => 'immutable_datetime'];
    }

    public function newEloquentBuilder(mixed $query): BusinessBuilder
    {
        return new BusinessBuilder($query);
    }

    public function save(array $options = []): never
    {
        throw new \LogicException('La auditoría se agrega mediante el contexto del actor.');
    }

    public function delete(): never
    {
        throw new \LogicException('La auditoría es de solo anexado.');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
