<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Presentation extends ModelBase
{
    protected $table = 'presentations';

    protected $fillable = ['product_id', 'code', 'name', 'barcode', 'factor', 'fractional', 'active'];

    protected const DELETABLE = true;

    protected function casts(): array
    {
        return ['factor' => 'decimal:4', 'fractional' => 'boolean', 'active' => 'boolean'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id')->withTrashed();
    }

    public function quoteLines(): HasMany
    {
        return $this->hasMany(QuoteLine::class, 'presentation_id');
    }

    public function saleLines(): HasMany
    {
        return $this->hasMany(SaleLine::class, 'presentation_id');
    }

    public function purchaseLines(): HasMany
    {
        return $this->hasMany(PurchaseLine::class, 'presentation_id');
    }
}
