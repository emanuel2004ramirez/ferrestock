<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Unit extends ModelBase
{
    protected $table = 'units';

    protected $fillable = ['code', 'name', 'fractional', 'active'];

    protected const DELETABLE = true;

    protected function casts(): array
    {
        return ['fractional' => 'boolean', 'active' => 'boolean'];
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'unit_id');
    }
}
