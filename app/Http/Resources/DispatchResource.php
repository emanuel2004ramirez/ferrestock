<?php

namespace App\Http\Resources;

use App\FerreStock\DispatchService;
use App\Models\Dispatch;
use App\Models\DispatchLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Representación explícita de un despacho para la API interna. Nunca incluye el identificador
 * público ni los datos del código QR.
 *
 * @mixin Dispatch
 */
class DispatchResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'status' => $this->status,
            'status_label' => Dispatch::STATUSES[$this->status] ?? $this->status,
            'queue_date' => $this->queue_date,
            'queue_number' => $this->queue_number,
            'sale_id' => $this->sale_id,
            'location' => ['id' => $this->location_id, 'name' => $this->location->name, 'kind' => $this->location->kind],
            'lines' => $this->dispatchLines->map(fn (DispatchLine $line): array => [
                'id' => $line->id,
                'sku' => $line->saleLine->product_sku,
                'product' => $line->saleLine->product_name,
                'quantity' => $line->reservation->quantity,
                'delivered' => $line->reservation->consumed,
                'pending' => DispatchService::pending($line->reservation),
            ])->all(),
        ];
    }
}
