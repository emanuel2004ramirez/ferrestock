<?php

namespace App\Http\Resources;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CatalogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $extra = $this->resource instanceof Product ? ['image_url' => $this->resource->imageUrl()] : [];

        return $extra + $this->resource->only(['id', ...$this->resource->getFillable(), 'deleted_at']);
    }
}
