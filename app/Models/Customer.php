<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends ModelBase
{
    public const KINDS = ['counter' => 'Mostrador', 'person' => 'Persona', 'business' => 'Empresa'];

    protected $table = 'customers';

    protected $fillable = ['code', 'name', 'kind', 'tax_id', 'email', 'active'];

    protected const DELETABLE = true;

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class, 'customer_id');
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class, 'customer_id');
    }
}
