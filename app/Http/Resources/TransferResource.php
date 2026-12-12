<?php

namespace App\Http\Resources;

use App\FerreStock\Queries;
use App\FerreStock\TransferService;
use App\Models\Transfer;
use App\Models\TransferLine;
use App\Models\TransferReceipt;
use App\Models\TransferReceiptLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Representación de un traslado: por línea muestra lo solicitado, lo despachado, lo que sigue en
 * tránsito, lo recibido en destino y lo resuelto por retorno o pérdida, junto con las acciones
 * que el usuario autenticado puede ejecutar.
 *
 * @mixin Transfer
 */
class TransferResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'status_label' => Transfer::STATUSES[$this->status] ?? $this->status,
            'origin' => ['id' => $this->origin_id, 'name' => $this->origin->name, 'kind' => $this->origin->kind],
            'destination' => ['id' => $this->destination_id, 'name' => $this->destination->name, 'kind' => $this->destination->kind],
            'lines' => $this->transferLines->map(fn (TransferLine $line): array => [
                'id' => $line->id,
                'product_id' => $line->product_id,
                'sku' => $line->product->sku,
                'product' => $line->product->name,
                'requested' => $line->quantity,
                'shipped' => $line->shipped,
                'in_transit' => TransferService::inTransit($line),
                'received' => $line->received,
                'resolved' => $line->resolved,
            ])->all(),
            'receipts' => $this->whenLoaded('transferReceipts', fn () => $this->transferReceipts->map(fn (TransferReceipt $receipt): array => [
                'id' => $receipt->id,
                'kind' => $receipt->kind,
                'location' => $receipt->location->name,
                'reason' => $receipt->reason,
                'created_at' => $receipt->created_at?->toIso8601String(),
                'lines' => $receipt->transferReceiptLines->map(fn (TransferReceiptLine $detail): array => [
                    'transfer_line_id' => $detail->transfer_line_id,
                    'quantity' => $detail->quantity,
                ])->all(),
            ])->all()),
            'actions' => app(Queries::class)->transferActions($this->resource, $request->user()),
        ];
    }
}
