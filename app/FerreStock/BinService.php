<?php

namespace App\FerreStock;

use App\Models\BinAllocation;
use App\Models\Location;
use App\Models\Product;
use App\Models\Stock;
use App\Models\StorageBin;

final class BinService
{
    public function __construct(private Operation $operations, private Actor $actor, private Inventory $inventory) {}

    public function create(int $location, array $parts): int
    {
        return $this->operations->run('bin.create', ['admin'], function () use ($location, $parts) {
            Catalog::active(Location::class, $location);
            $fields = [];
            foreach (['aisle', 'shelf', 'level', 'position'] as $key) {
                $value = $parts[$key] ?? null;
                RuleViolation::ensure(is_string($value) && (bool) preg_match('/^[a-zA-Z0-9]{1,16}$/D', $value), 'Coordenada física inválida.');
                $fields[$key] = strtoupper($value);
            }
            $identity = ['location_id' => $location, 'code' => implode('-', $fields)];
            RuleViolation::ensure(! StorageBin::withTrashed()->where($identity)->exists(), 'Posición duplicada en la bodega.');

            return StorageBin::create($identity + $fields)->id;
        });
    }

    /** Un extremo nulo representa existencias sin ubicar de la misma bodega. */
    public function move(int $product, int $location, ?int $from, ?int $to, mixed $quantity, string $key): void
    {
        $payload = func_get_args();
        $this->operations->run('bin.move', ['admin', 'warehouse'], function () use ($product, $location, $from, $to, $quantity) {
            Catalog::active(Product::class, $product);
            Catalog::active(Location::class, $location);
            RuleViolation::ensure($from !== $to, 'Selecciona posiciones diferentes.');
            $amount = $this->inventory->quantity($product, $quantity);
            $stock = Stock::where(['product_id' => $product, 'location_id' => $location])->lockForUpdate()->first();
            RuleViolation::ensure($stock !== null, 'Sin existencias en este punto.');
            foreach ([$from, $to] as $bin) {
                if ($bin !== null) {
                    RuleViolation::ensure(StorageBin::whereKey($bin)->where('location_id', $location)->exists(), 'La posición pertenece a otro punto o no existe.');
                }
            }
            if ($from === null) {
                $used = $stock->allocations()->get()->reduce(fn ($sum, $row) => Decimal::add($sum, $row->quantity), Decimal::ZERO);
                RuleViolation::ensure(Decimal::atLeast(Decimal::sub($stock->physical, $used), $amount), 'Saldo sin ubicar insuficiente.');
            } else {
                $source = $stock->allocations()->where('storage_bin_id', $from)->lockForUpdate()->first();
                RuleViolation::ensure($source && Decimal::atLeast($source->quantity, $amount), 'Cantidad en origen insuficiente.');
                $source->update(['quantity' => Decimal::sub($source->quantity, $amount)]);
            }
            if ($to !== null) {
                $target = $stock->allocations()->firstOrNew(['storage_bin_id' => $to]);
                $target->quantity = Decimal::add($target->quantity ?? '0', $amount);
                $target->save();
            }
        }, $key, $payload, $location);
    }

    public function positions(int $product, int $location): array
    {
        $this->actor->authorize(['admin', 'warehouse'], $location);

        return BinAllocation::whereHas('stock', fn ($q) => $q->where(['product_id' => $product, 'location_id' => $location]))
            ->where('quantity', '>', 0)->with('storageBin')->orderBy('id')->get()
            ->map(fn (BinAllocation $row) => ['id' => $row->storage_bin_id, 'code' => $row->storageBin->code, 'quantity' => $row->quantity])->all();
    }

    /** Las salidas físicas siguen el mismo orden que la lista de preparación. */
    public static function withdraw(Stock $stock, string $amount): void
    {
        foreach ($stock->allocations()->where('quantity', '>', 0)->orderBy('id')->lockForUpdate()->get() as $row) {
            $take = Decimal::atLeast($amount, $row->quantity) ? $row->quantity : $amount;
            $row->update(['quantity' => Decimal::sub($row->quantity, $take)]);
            $amount = Decimal::sub($amount, $take);
            if ($amount === Decimal::ZERO) {
                break;
            }
        }
    }
}
