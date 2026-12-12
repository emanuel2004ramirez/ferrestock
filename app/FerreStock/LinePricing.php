<?php

namespace App\FerreStock;

use App\Models\Presentation;
use App\Models\Product;
use App\Models\SaleLine;
use App\Models\Unit;

class LinePricing
{
    public function scan(string $barcode): array
    {
        app(Actor::class)->authorize(['admin', 'cashier', 'warehouse']);
        $pack = Presentation::where('barcode', Barcode::normalize($barcode))->where('active', true)->firstOrFail();

        return $this->build(['product_id' => $pack->product_id, 'presentation_id' => $pack->id, 'quantity' => 1]) + ['barcode' => $pack->barcode];
    }

    public function build(array $input, bool $purchase = false): array
    {
        $product = Catalog::active(Product::class, (int) ($input['product_id'] ?? 0));
        $unit = Catalog::active(Unit::class, $product->unit_id);
        $presentation = isset($input['presentation_id']) ? Catalog::active(Presentation::class, (int) $input['presentation_id']) : null;
        RuleViolation::ensure(! $presentation || $presentation->product_id === $product->id, 'La presentación no corresponde al producto.');

        $factor = $presentation?->factor ?? '1.0000';
        $quantity = Decimal::quantity($input['quantity'] ?? null, $presentation?->fractional ?? $unit->fractional);
        $exact = bcmul($factor, $quantity, 8);
        $baseQuantity = bcadd($exact, '0', 4);
        RuleViolation::ensure(bccomp($exact, $baseQuantity, 8) === 0, 'La conversión excede cuatro decimales.');
        $baseQuantity = Decimal::quantity($baseQuantity, $unit->fractional);

        $snapshot = [
            'product_id' => $product->id, 'presentation_id' => $presentation?->id,
            'product_sku' => $product->sku, 'product_name' => $product->name,
            'description' => $product->description ?? $product->name, 'unit_label' => $presentation?->name ?? $unit->name,
            'factor' => $factor, 'quantity' => $quantity, 'base_quantity' => $baseQuantity,
        ];
        if ($purchase) {
            return $snapshot + ['unit_cost' => Decimal::money($input['unit_cost'] ?? null)];
        }
        $price = Decimal::roundMoney(bcmul($product->price, $factor, 6));
        $discount = Decimal::money($input['discount'] ?? '0');
        $gross = Decimal::roundMoney(bcmul($price, $quantity, 6));
        RuleViolation::ensure(Decimal::atLeast($gross, $discount), 'El descuento supera el importe bruto.');

        return $snapshot + [
            'unit_price' => $price, 'discount' => $discount, 'subtotal' => bcsub($gross, $discount, 2),
        ];
    }

    public function revalidate(SaleLine $line): void
    {
        $current = $this->build($line->only(['product_id', 'presentation_id', 'quantity', 'discount']));
        foreach (['factor', 'base_quantity', 'unit_price', 'subtotal'] as $field) {
            RuleViolation::ensure(bccomp($current[$field], $line->$field, 4) === 0, 'El precio o la conversión cambió. Actualiza el borrador o emite una nueva cotización.');
        }
    }

    public function total(iterable $lines): string
    {
        $total = '0.00';
        foreach ($lines as $line) {
            $total = bcadd($total, $line->subtotal, 2);
        }

        return Decimal::money($total);
    }
}
