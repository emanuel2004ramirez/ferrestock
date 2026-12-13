<?php

namespace App\Http\Resources;

use App\FerreStock\Decimal;
use App\FerreStock\DispatchService;
use App\Models\Delivery;
use App\Models\DeliveryLine;
use App\Models\Dispatch;
use App\Models\Refund;
use App\Models\Reservation;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\SalesReturn;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Venta con sus cantidades vendidas, entregadas, canceladas, devueltas y pendientes, las reservas por
 * ubicación, las entregas con lo que aún se puede devolver, y el historial de cancelaciones, devoluciones
 * y reembolsos vinculados a cada pago original. Las acciones dependen del rol y del estado.
 *
 * @mixin Sale
 */
class SaleResource extends JsonResource
{
    public const STATUSES = ['confirmed' => 'Confirmada', 'voided' => 'Anulada'];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $deliveries = $this->dispatches->flatMap->deliveries;
        $deliveryLines = $deliveries->flatMap->deliveryLines;
        $returned = fn (SaleLine $line): string => $deliveryLines
            ->filter(fn (DeliveryLine $item) => $item->dispatchLine->sale_line_id === $line->id)
            ->flatMap->salesReturnLines->reduce(fn (string $sum, $detail) => Decimal::add($sum, (string) $detail->quantity), Decimal::ZERO);
        $pending = fn (SaleLine $line): string => $line->reservations->reduce(fn (string $sum, Reservation $reservation) => Decimal::add($sum, DispatchService::pending($reservation)), Decimal::ZERO);
        $returnable = fn (DeliveryLine $item): string => Decimal::sub((string) $item->quantity, $item->salesReturnLines->reduce(fn (string $sum, $detail) => Decimal::add($sum, (string) $detail->quantity), Decimal::ZERO));
        $refunds = fn ($collection): array => $collection->map(fn (Refund $refund): array => ['payment_id' => $refund->payment_id, 'amount' => $refund->amount])->all();
        $confirmed = $this->status === 'confirmed';
        $isAdmin = $request->user()->isAdmin();
        $anyPending = $this->saleLines->contains(fn (SaleLine $line) => bccomp($pending($line), '0', 4) > 0);

        return [
            'id' => $this->id,
            'number' => 'V-'.$this->id,
            'status' => $this->status,
            'status_label' => self::STATUSES[$this->status] ?? $this->status,
            'fulfillment' => $this->fulfillment(),
            'fulfillment_label' => Sale::FULFILLMENT[$this->fulfillment()],
            'total' => $this->total,
            'reason' => $this->reason,
            'confirmed_at' => $this->confirmed_at?->toIso8601String(),
            'customer' => ['id' => $this->customer_id, 'name' => $this->customer->name],
            'lines' => $this->saleLines->map(fn (SaleLine $line): array => [
                'id' => $line->id,
                'sku' => $line->product_sku,
                'product' => $line->product_name,
                'sold' => $line->base_quantity,
                'delivered' => $line->delivered,
                'cancelled' => $line->cancelled,
                'returned' => $returned($line),
                'pending' => $pending($line),
                'reservations' => $line->reservations->map(fn (Reservation $reservation): array => [
                    'id' => $reservation->id,
                    'location' => ['id' => $reservation->location_id, 'name' => $reservation->location->name],
                    'quantity' => $reservation->quantity,
                    'delivered' => $reservation->consumed,
                    'released' => $reservation->released,
                    'pending' => DispatchService::pending($reservation),
                ])->all(),
            ])->all(),
            'dispatches' => $this->dispatches->map(fn (Dispatch $dispatch): array => [
                'id' => $dispatch->id,
                'reference' => $dispatch->reference,
                'queue_number' => $dispatch->queue_number,
                'status' => $dispatch->status,
                'status_label' => Dispatch::STATUSES[$dispatch->status],
                'location' => ['id' => $dispatch->location_id, 'name' => $dispatch->location->name],
            ])->values()->all(),
            'deliveries' => $deliveries->map(fn (Delivery $delivery): array => [
                'id' => $delivery->id,
                'dispatch_id' => $delivery->dispatch_id,
                'location' => ['id' => $delivery->dispatch->location_id, 'name' => $delivery->dispatch->location->name],
                'delivered_at' => $delivery->delivered_at?->toIso8601String(),
                'lines' => $delivery->deliveryLines->map(fn (DeliveryLine $item): array => [
                    'id' => $item->id,
                    'sale_line_id' => $item->dispatchLine->sale_line_id,
                    'delivered' => $item->quantity,
                    'returned' => Decimal::sub((string) $item->quantity, $returnable($item)),
                    'returnable' => $returnable($item),
                ])->all(),
            ])->values()->all(),
            'payments' => $this->payments->map(fn ($payment): array => [
                'id' => $payment->id,
                'method' => $payment->method,
                'applied' => $payment->applied,
                'refunded' => $payment->refunds->reduce(fn (string $sum, Refund $refund) => bcadd($sum, (string) $refund->amount, 2), '0.00'),
            ])->all(),
            'cancellations' => $this->cancellations->map(fn ($cancellation): array => [
                'id' => $cancellation->id,
                'reason' => $cancellation->reason,
                'created_at' => $cancellation->created_at?->toIso8601String(),
                'lines' => $cancellation->cancellationLines->map(fn ($item): array => ['reservation_id' => $item->reservation_id, 'quantity' => $item->quantity])->all(),
                'refunds' => $refunds($cancellation->refunds),
            ])->all(),
            'returns' => $deliveries->flatMap->salesReturns->map(fn (SalesReturn $return): array => [
                'id' => $return->id,
                'delivery_id' => $return->delivery_id,
                'location' => $return->location->name,
                'reason' => $return->reason,
                'created_at' => $return->created_at?->toIso8601String(),
                'lines' => $return->salesReturnLines->map(fn ($item): array => [
                    'delivery_line_id' => $item->delivery_line_id, 'quantity' => $item->quantity, 'condition' => $item->condition,
                ])->all(),
                'refunds' => $refunds($return->refunds),
            ])->values()->all(),
            'actions' => [
                'reassign' => $confirmed && $anyPending,
                'cancel_pending' => $confirmed && $isAdmin && $anyPending,
                'void' => $confirmed && $isAdmin && ! $this->saleLines->contains(fn (SaleLine $line) => bccomp((string) $line->delivered, '0', 4) > 0),
                'return' => $confirmed && $isAdmin && $deliveryLines->contains(fn (DeliveryLine $item) => bccomp($returnable($item), '0', 4) > 0),
            ],
        ];
    }
}
