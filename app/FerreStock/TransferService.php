<?php

namespace App\FerreStock;

use App\Models\Location;
use App\Models\Product;
use App\Models\Transfer;
use App\Models\TransferLine;
use App\Models\TransferReceipt;
use App\Models\TransferReceiptLine;

class TransferService
{
    public function __construct(private Operation $operations, private Inventory $inventory, private Actor $actor) {}

    public function request(int $origin, int $destination, array $products, string $key): int
    {
        return $this->operations->run('transfer.request', ['admin'], function () use ($origin, $destination, $products) {
            RuleViolation::ensure($origin !== $destination && $products !== [], 'Indica ubicaciones diferentes y productos.');
            Catalog::active(Location::class, $origin);
            Catalog::active(Location::class, $destination);
            $transfer = Transfer::create(['origin_id' => $origin, 'destination_id' => $destination, 'status' => 'requested']);
            foreach ($products as $product => $value) {
                Catalog::active(Product::class, (int) $product);
                TransferLine::create([
                    'transfer_id' => $transfer->id, 'product_id' => $product, 'quantity' => $this->inventory->quantity((int) $product, $value),
                ]);
            }

            return $transfer->id;
        }, $key, [$origin, $destination, $products]);
    }

    public function prepare(int $id, string $key): int
    {
        return $this->originStep($id, $key, 'prepare', 'requested', 'preparing');
    }

    public function ship(int $id, string $key): int
    {
        return $this->originStep($id, $key, 'ship', 'preparing', 'dispatched');
    }

    public function cancel(int $id, string $key): int
    {
        return $this->operations->run('transfer.cancel', ['admin'], function () use ($id) {
            $transfer = Transfer::findOrFail($id);
            RuleViolation::ensure(in_array($transfer->status, ['requested', 'preparing'], true), 'Resuelve la mercancía en tránsito mediante retorno, recepción o pérdida.');
            if ($transfer->status === 'preparing') {
                foreach ($transfer->transferLines as $line) {
                    $this->inventory->apply($line, 'transfer_release', $line->product_id, $transfer->origin_id, $line->quantity,
                        reserved: Decimal::sub('0', $line->quantity));
                }
            }
            $transfer->update(['status' => 'cancelled']);

            return $id;
        }, $key, [$id]);
    }

    private function originStep(int $id, string $key, string $step, string $previous, string $next): int
    {
        return $this->operations->run('transfer.'.$step, ['admin', 'warehouse'], function () use ($id, $previous, $next) {
            $transfer = Transfer::findOrFail($id);
            RuleViolation::ensure($transfer->status === $previous, 'El traslado no está en el estado requerido.');
            Catalog::active(Location::class, $transfer->origin_id);
            Catalog::active(Location::class, $transfer->destination_id);
            foreach ($transfer->transferLines as $line) {
                Catalog::active(Product::class, $line->product_id);
                if ($next === 'preparing') {
                    $this->inventory->apply($line, 'transfer_reserve', $line->product_id, $transfer->origin_id, $line->quantity, reserved: $line->quantity);
                } else {
                    $delta = Decimal::sub('0', $line->quantity);
                    $this->inventory->apply($line, 'transfer_ship', $line->product_id, $transfer->origin_id, $line->quantity, $delta, $delta);
                    $line->update(['shipped' => $line->quantity]);
                }
            }
            $transfer->update(['status' => $next]);

            return $id;
        }, $key, [$id], permission: fn () => $this->actor->authorize(['admin', 'warehouse'], Transfer::findOrFail($id)->origin_id));
    }

    public function receive(int $id, array $quantities, string $key): int
    {
        return $this->resolve($id, $quantities, 'destination', null, $key);
    }

    public function difference(int $id, array $quantities, string $kind, string $reason, string $key): int
    {
        RuleViolation::ensure(in_array($kind, ['return', 'loss'], true), 'La diferencia debe registrarse como retorno o pérdida.');

        return $this->resolve($id, $quantities, $kind, Catalog::reason($reason), $key);
    }

    private function resolve(int $id, array $quantities, string $kind, ?string $reason, string $key): int
    {
        $roles = $kind === 'destination' ? ['admin', 'warehouse'] : ['admin'];

        return $this->operations->run('transfer.resolve', $roles, function () use ($id, $quantities, $kind, $reason) {
            $transfer = Transfer::findOrFail($id);
            $location = $kind === 'return' ? $transfer->origin_id : $transfer->destination_id;
            RuleViolation::ensure(in_array($transfer->status, ['dispatched', 'partial'], true) && $quantities !== [], 'Se requieren cantidades en tránsito.');
            Catalog::active(Location::class, $location);
            $receipt = TransferReceipt::create(['transfer_id' => $id, 'location_id' => $location, 'kind' => $kind, 'reason' => $reason]);
            foreach ($quantities as $lineId => $value) {
                $line = $transfer->transferLines()->find($lineId);
                RuleViolation::ensure($line !== null, 'La línea no pertenece al traslado.');
                $quantity = $this->inventory->quantity($line->product_id, $value);
                RuleViolation::ensure(Decimal::atLeast(self::inTransit($line), $quantity), 'La cantidad supera lo que sigue en tránsito.');
                $detail = TransferReceiptLine::create(['transfer_receipt_id' => $receipt->id, 'transfer_line_id' => $line->id, 'quantity' => $quantity]);
                if ($kind !== 'loss') {
                    $this->inventory->apply($detail, 'transfer_'.$kind, $line->product_id, $location, $quantity, $quantity);
                }
                $column = $kind === 'destination' ? 'received' : 'resolved';
                $line->update([$column => Decimal::add($line->$column, $quantity)]);
            }
            $pending = $transfer->transferLines()->whereRaw('shipped > received + resolved')->exists();
            $difference = $transfer->transferLines()->where('resolved', '>', 0)->exists();
            $status = match (true) {
                $pending => 'partial',
                $difference => 'closed_with_difference',
                default => 'received',
            };
            $transfer->update(['status' => $status]);
            $this->actor->audit($transfer->getTable(), $id, 'transit_resolved', metadata: ['receipt_id' => $receipt->id, 'kind' => $kind]);

            return $receipt->id;
        }, $key, [$id, $quantities, $kind, $reason],
            permission: fn () => $this->actor->authorize($roles, Transfer::findOrFail($id)->destination_id));
    }

    public static function inTransit(TransferLine $line): string
    {
        return Decimal::sub(Decimal::sub($line->shipped, $line->received), $line->resolved);
    }
}
