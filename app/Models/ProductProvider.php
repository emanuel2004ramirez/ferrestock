<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductProvider extends ModelBase
{
    protected $table = 'product_providers';

    protected $fillable = ['product_id', 'provider_id', 'supplier_sku'];

    protected const DELETABLE = true;

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id')->withTrashed();
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class, 'provider_id')->withTrashed();
    }
}
