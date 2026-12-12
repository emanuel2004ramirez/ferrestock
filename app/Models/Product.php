<?php

namespace App\Models;

use App\FerreStock\ProductImage;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Product extends ModelBase
{
    protected $table = 'products';

    protected $fillable = ['sku', 'name', 'description', 'unit_id', 'category_id', 'brand_id', 'price', 'active'];

    protected const DELETABLE = true;

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'active' => 'boolean'];
    }

    public function imageUrl(): ?string
    {
        return ProductImage::url($this->image_path);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id')->withTrashed();
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id')->withTrashed();
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class, 'brand_id')->withTrashed();
    }

    public function productProviders(): HasMany
    {
        return $this->hasMany(ProductProvider::class, 'product_id');
    }

    public function stocks(): HasMany
    {
        return $this->hasMany(Stock::class, 'product_id');
    }

    public function presentations(): HasMany
    {
        return $this->hasMany(Presentation::class, 'product_id');
    }

    public function quoteLines(): HasMany
    {
        return $this->hasMany(QuoteLine::class, 'product_id');
    }

    public function saleLines(): HasMany
    {
        return $this->hasMany(SaleLine::class, 'product_id');
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class, 'product_id');
    }

    public function purchaseLines(): HasMany
    {
        return $this->hasMany(PurchaseLine::class, 'product_id');
    }

    public function transferLines(): HasMany
    {
        return $this->hasMany(TransferLine::class, 'product_id');
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(Adjustment::class, 'product_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(Movement::class, 'product_id');
    }

    public function providers(): HasManyThrough
    {
        return $this->hasManyThrough(Provider::class, ProductProvider::class, 'product_id', 'id', 'id', 'provider_id');
    }
}
