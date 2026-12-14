<?php

namespace App\FerreStock;

use App\Models\Adjustment;
use App\Models\Location;
use App\Models\ModelBase;
use App\Models\Movement;
use App\Models\Product;
use App\Models\Stock;
use App\Models\Unit;

class Inventory
{
    public function __construct(private Operation $operations) {}

    public function quantity(int $product, mixed $value): string
    {
        $record = Product::withTrashed()->findOrFail($product);
        $unit = Unit::withTrashed()->findOrFail($record->unit_id);

        return Decimal::quantity($value, $unit->fractional);
    }

    public function balance(int $product, int $location): Stock
    {
        return Stock::where(['product_id' => $product, 'location_id' => $location])->firstOrNew([
            'product_id' => $product, 'location_id' => $location,
        ], ['physical' => '0', 'reserved' => '0', 'damaged' => '0', 'minimum' => '0']);
    }

    public static function available(Stock $balance): string
    {
        return Decimal::sub(Decimal::sub($balance->physical, $balance->reserved), $balance->damaged);
    }

    /** Lo que se puede vender hoy de un producto, sumando todas las ubicaciones activas. */
    public static function totalAvailable(int $product): string
    {
        return Stock::where('product_id', $product)->whereHas('location', fn ($location) => $location->where('active', true))->get()
            ->reduce(fn (string $total, Stock $balance) => Decimal::add($total, self::available($balance)), Decimal::ZERO);
    }

    public function apply(ModelBase $origin, string $kind, int $product, int $location, string $quantity, string $physical = '0', string $reserved = '0', string $damaged = '0'): void
    {
        RuleViolation::ensure($this->operations->allowsBusinessWrite() && $origin->exists, 'Se requiere un documento persistido dentro de la operación.');
        $balance = $this->balance($product, $location);
        $changes = ['physical' => $physical, 'reserved' => $reserved, 'damaged' => $damaged];
        foreach ($changes as $field => $delta) {
            $updated = Decimal::add($balance->$field, $delta);
            RuleViolation::ensure(Decimal::atLeast($updated, '0'), 'El movimiento dejaría un saldo negativo.');
            $balance->$field = Decimal::parse($updated);
        }
        RuleViolation::ensure(Decimal::atLeast(self::available($balance), '0'), 'Existencia disponible insuficiente en la ubicación.');
        if (bccomp($physical, '0', 4) < 0) {
            BinService::withdraw($balance, Decimal::sub('0', $physical));
        }
        $balance->save();
        Movement::create([
            'product_id' => $product, 'location_id' => $location, 'quantity' => $quantity, 'kind' => $kind,
            'origin_type' => $origin->getMorphClass(), 'origin_id' => $origin->id,
            'physical_delta' => $physical, 'reserved_delta' => $reserved, 'damaged_delta' => $damaged,
        ]);
    }

    public function minimum(int $product, int $location, mixed $quantity): void
    {
        $this->operations->run('stock.minimum', ['admin'], function () use ($product, $location, $quantity) {
            Catalog::active(Product::class, $product);
            Catalog::active(Location::class, $location);
            $balance = $this->balance($product, $location);
            $balance->minimum = Decimal::parse($quantity) === Decimal::ZERO ? Decimal::ZERO : $this->quantity($product, $quantity);
            $balance->save();
        });
    }

    public function adjust(int $product, int $location, string $kind, mixed $quantity, string $reason, string $key): int
    {
        $payload = func_get_args();

        return $this->operations->run('stock.adjust', ['admin'], function () use ($product, $location, $kind, $quantity, $reason) {
            Catalog::active(Product::class, $product);
            Catalog::active(Location::class, $location);
            $balance = $this->balance($product, $location);
            $quantity = $kind === 'count' && Decimal::parse($quantity) === Decimal::ZERO ? Decimal::ZERO : $this->quantity($product, $quantity);
            $delta = Decimal::sub('0', $quantity);
            [$physical, $damaged] = match ($kind) {
                'initial' => [$quantity, '0'],
                'count' => [Decimal::sub($quantity, $balance->physical), '0'],
                'loss' => [$delta, '0'],
                'damage' => ['0', $quantity],
                'repair' => ['0', $delta],
                default => throw new RuleViolation('Tipo de ajuste inválido.'),
            };
            RuleViolation::ensure($kind !== 'initial' || ! Movement::where(['product_id' => $product, 'location_id' => $location])->exists(), 'La entrada inicial requiere un historial vacío.');
            $document = Adjustment::create([
                'product_id' => $product, 'location_id' => $location, 'quantity' => $quantity, 'kind' => $kind, 'reason' => Catalog::reason($reason),
            ]);
            $this->apply($document, $kind, $product, $location, ltrim($physical !== '0' ? $physical : $damaged, '-'), $physical, '0', $damaged);

            return $document->id;
        }, $key, $payload);
    }
}
