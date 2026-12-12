<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Provider extends ModelBase
{
    protected $table = 'providers';

    protected $fillable = ['code', 'name', 'tax_id', 'email', 'active'];

    protected const DELETABLE = true;

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function productProviders(): HasMany
    {
        return $this->hasMany(ProductProvider::class, 'provider_id');
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class, 'provider_id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(Receipt::class, 'provider_id');
    }

    public function products(): HasManyThrough
    {
        return $this->hasManyThrough(Product::class, ProductProvider::class, 'provider_id', 'id', 'id', 'product_id');
    }
}
