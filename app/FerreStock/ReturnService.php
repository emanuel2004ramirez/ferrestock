<?php

namespace App\FerreStock;

use App\Models\Delivery;
use App\Models\Location;
use App\Models\SalesReturn;
use App\Models\SalesReturnLine;

class ReturnService
{
    public function __construct(private Operation $operations, private Inventory $inventory, private Payments $payments) {}

    public static function returnedForSaleLine(int $id): string
    {
        $amounts = SalesReturnLine::whereHas('deliveryLine.dispatchLine', fn ($query) => $query->where('sale_line_id', $id))->pluck('quantity');

        return self::sum($amounts);
    }

    private static function sum(iterable $amounts): string
    {
        $sum = Decimal::ZERO;
        foreach ($amounts as $amount) {
            $sum = Decimal::add($sum, (string) $amount);
        }

        return $sum;
    }

    public function record(int $deliveryId, int $location, array $items, string $reason, string $key, mixed $refund = null): int
    {
        return $this->operations->run('sale.return', ['admin'], function () use ($deliveryId, $location, $items, $reason, $refund) {
            Catalog::active(Location::class, $location);
            $delivery = Delivery::findOrFail($deliveryId);
            $sale = $delivery->dispatch->sale;
            RuleViolation::ensure($sale->status === 'confirmed' && $items !== [], 'Se requiere una entrega de una venta confirmada y productos a devolver.');
            $document = SalesReturn::create(['delivery_id' => $deliveryId, 'location_id' => $location, 'reason' => Catalog::reason($reason)]);
            $credit = '0.00';
            foreach ($items as $input) {
                $item = $delivery->deliveryLines()->find($input['delivery_line_id'] ?? 0);
                RuleViolation::ensure($item !== null, 'La línea no pertenece a la entrega original.');
                $line = $item->dispatchLine->saleLine;
                $condition = $input['condition'] ?? '';
                RuleViolation::ensure(in_array($condition, ['fit', 'damaged'], true), 'Selecciona el estado del producto devuelto.');
                $quantity = $this->inventory->quantity($line->product_id, $input['quantity'] ?? null);
                $returned = self::sum($item->salesReturnLines()->pluck('quantity'));
                RuleViolation::ensure(Decimal::atLeast(Decimal::sub($item->quantity, $returned), $quantity), 'La devolución supera lo entregado pendiente de devolver.');
                $previous = Decimal::add($line->cancelled, self::returnedForSaleLine($line->id));
                $credit = bcadd($credit, $this->payments->credit($line->subtotal, $line->base_quantity, $previous, $quantity), 2);
                $detail = SalesReturnLine::create([
                    'sales_return_id' => $document->id, 'delivery_line_id' => $item->id, 'quantity' => $quantity, 'condition' => $condition,
                ]);
                $this->inventory->apply($detail, 'return_'.$condition, $line->product_id, $location, $quantity, $quantity, damaged: $condition === 'damaged' ? $quantity : '0');
            }
            $amount = $refund === null ? $credit : Decimal::money($refund);
            RuleViolation::ensure(Decimal::atLeast($credit, $amount), 'El reembolso supera el valor de la devolución.');
            $this->payments->refund($sale, $document, $amount);

            return $document->id;
        }, $key, [$deliveryId, $location, $items, $reason, $refund]);
    }
}
