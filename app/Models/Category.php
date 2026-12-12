<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends ModelBase
{
    protected $table = 'categories';

    protected $fillable = ['code', 'name', 'active'];

    protected const DELETABLE = true;

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'category_id');
    }
}
