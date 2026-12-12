<?php

namespace App\FerreStock;

use App\Models\Location;
use App\Models\Movement;
use App\Models\Product;
use App\Models\Provider;
use App\Models\Purchase;
use App\Models\PurchaseLine;
use App\Models\Receipt;
use App\Models\ReceiptLine;
use App\Models\ReceiptReversal;

class PurchaseService
{
    public function __construct(private Operation $operations, private Inventory $inventory, private LinePricing $pricing, private Actor $actor) {}

    public function draft(int $provider, array $items, ?int $id = null): int
    {
        return $this->operations->run('purchase.draft', ['admin'], function () use ($provider, $items, $id) {
            Catalog::active(Provider::class, $provider);
            $purchase = $id === null ? new Purchase(['status' => 'draft']) : Purchase::findOrFail($id);
            RuleViolation::ensure($purchase->status === 'draft', 'Solo se pueden editar compras en borrador.');
            $purchase->fill(['provider_id' => $provider])->save();
            foreach ($purchase->purchaseLines()->lockForUpdate()->get() as $line) {
                $line->delete();
            }
            foreach ($items as $item) {
                PurchaseLine::create($this->pricing->build($item, purchase: true) + ['purchase_id' => $purchase->id]);
            }

            return $purchase->id;
        });
    }

    public function approve(int $id): void
    {
        $this->operations->run('purchase.approve', ['admin'], function () use ($id) {
            $purchase = Purchase::findOrFail($id);
            Catalog::active(Provider::class, $purchase->provider_id);
            RuleViolation::ensure($purchase->status === 'draft' && $purchase->purchaseLines->isNotEmpty(), 'Se requiere una compra en borrador con productos.');
            foreach ($purchase->purchaseLines as $line) {
                Catalog::active(Product::class, $line->product_id);
            }
            $purchase->update(['status' => 'approved']);
        });
    }

    public function cancel(int $id, string $reason, string $key): int
    {
        return $this->operations->run('purchase.cancel', ['admin'], function () use ($id, $reason) {
            $purchase = Purchase::findOrFail($id);
            RuleViolation::ensure(in_array($purchase->status, ['draft', 'approved'], true)
                && ! $purchase->purchaseLines()->where('received', '>', 0)->exists(), 'Antes de cancelar, revierte las recepciones registradas.');
            $purchase->update(['status' => 'cancelled', 'reason' => Catalog::reason($reason)]);

            return $id;
        }, $key, [$id, $reason]);
    }

    public function receive(int $id, int $location, array $quantities, string $key): int
    {
        return $this->operations->run('purchase.receive', ['admin', 'warehouse'], function () use ($id, $location, $quantities) {
            $purchase = Purchase::findOrFail($id);
            RuleViolation::ensure($purchase->status === 'approved' && $quantities !== [], 'Se requiere compra aprobada con cantidades pendientes.');
            Catalog::active(Location::class, $location);
            Catalog::active(Provider::class, $purchase->provider_id);
            $receipt = Receipt::create([
                'purchase_id' => $id, 'provider_id' => $purchase->provider_id, 'location_id' => $location, 'received_at' => now(),
            ]);
            foreach ($quantities as $lineId => $value) {
                $line = $purchase->purchaseLines()->find($lineId);
                RuleViolation::ensure($line !== null, 'La línea no pertenece a la compra.');
                Catalog::active(Product::class, $line->product_id);
                $quantity = $this->inventory->quantity($line->product_id, $value);
                $received = Decimal::add($line->received, $quantity);
                RuleViolation::ensure(Decimal::atLeast($line->base_quantity, $received), 'La recepción supera lo pendiente.');
                ReceiptLine::create(['receipt_id' => $receipt->id, 'purchase_line_id' => $line->id, 'quantity' => $quantity, 'unit_cost' => $line->unit_cost]);
                $this->inventory->apply($receipt, 'purchase_receipt', $line->product_id, $location, $quantity, $quantity);
                $line->update(['received' => $received]);
            }
            if (! $purchase->purchaseLines()->whereColumn('received', '<', 'base_quantity')->exists()) {
                $purchase->update(['status' => 'received']);
            }
            $this->actor->audit($purchase->getTable(), $id, 'received_items', metadata: ['receipt_id' => $receipt->id]);

            return $receipt->id;
        }, $key, [$id, $location, $quantities], $location);
    }

    public function reverse(int $id, string $reason, string $key): int
    {
        return $this->operations->run('purchase.reverse', ['admin'], function () use ($id, $reason) {
            $receipt = Receipt::findOrFail($id);
            Catalog::active(Location::class, $receipt->location_id);
            RuleViolation::ensure(! $receipt->receiptReversal()->exists(), 'La recepción ya fue revertida.');
            $lines = $receipt->receiptLines()->with('purchaseLine')->get();
            foreach ($lines->pluck('purchaseLine.product_id')->unique() as $product) {
                $movements = Movement::where(['product_id' => $product, 'location_id' => $receipt->location_id]);
                $lastApplied = (clone $movements)->where(['origin_type' => $receipt->getTable(), 'origin_id' => $id])->max('id');
                RuleViolation::ensure($lastApplied && ! $movements->where('id', '>', $lastApplied)->where('physical_delta', '<>', 0)->exists(), 'Existen movimientos físicos posteriores en el saldo recibido.');
            }
            $reversal = ReceiptReversal::create(['receipt_id' => $id, 'reason' => Catalog::reason($reason)]);
            foreach ($lines as $detail) {
                $line = $detail->purchaseLine;
                $delta = Decimal::sub('0', $detail->quantity);
                $this->inventory->apply($reversal, 'receipt_reversal', $line->product_id, $receipt->location_id, $detail->quantity, $delta);
                $line->update(['received' => Decimal::add($line->received, $delta)]);
            }
            $receipt->purchase->update(['status' => 'approved']);

            return $reversal->id;
        }, $key, [$id, $reason]);
    }
}
