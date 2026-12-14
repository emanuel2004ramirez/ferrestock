<?php

namespace App\FerreStock;

use App\Models\Customer;
use App\Models\Quote;
use App\Models\QuoteLine;
use Carbon\CarbonImmutable;

class QuoteService
{
    public function __construct(private Operation $operations, private LinePricing $pricing) {}

    public function draft(int $customer, string $validUntil, array $lines, ?int $id = null, ?string $key = null): int
    {
        return $this->operations->run('quote.draft', ['admin', 'cashier'], function () use ($customer, $validUntil, $lines, $id) {
            Catalog::active(Customer::class, $customer);
            RuleViolation::ensure((bool) preg_match('/^\d{4}-\d{2}-\d{2}$/D', $validUntil), 'Usa una fecha de vigencia YYYY-MM-DD.');
            [$year, $month, $day] = explode('-', $validUntil);
            RuleViolation::ensure(checkdate((int) $month, (int) $day, (int) $year), 'Fecha de vigencia inválida.');
            $until = CarbonImmutable::createFromFormat('!Y-m-d', $validUntil)->endOfDay()->startOfSecond();
            RuleViolation::ensure($until->isFuture(), 'La vigencia debe terminar en el futuro.');

            $quote = $id === null ? new Quote(['status' => 'draft']) : Quote::findOrFail($id);
            RuleViolation::ensure($quote->status === 'draft', 'Solo se puede editar una cotización en borrador.');
            $quote->fill(['customer_id' => $customer, 'valid_until' => $until])->save();
            foreach ($quote->quoteLines()->lockForUpdate()->get() as $old) {
                $old->delete();
            }
            $current = [];
            $wanted = [];
            foreach ($lines as $input) {
                $line = QuoteLine::create($this->pricing->build($input) + ['quote_id' => $quote->id]);
                $current[] = $line;
                // Un producto puede venir en varias líneas o presentaciones: se compara la suma en unidades base.
                $wanted[$line->product_id] = Decimal::add($wanted[$line->product_id] ?? Decimal::ZERO, $line->base_quantity);
                RuleViolation::ensure(
                    Decimal::atLeast(Inventory::totalAvailable($line->product_id), $wanted[$line->product_id]),
                    "No hay existencias suficientes de {$line->product_name}. No se puede cotizar.",
                );
            }
            $quote->update(['total' => $this->pricing->total($current)]);

            return $quote->id;
        }, $key, [$customer, $validUntil, $lines, $id]);
    }

    public function transition(int $id, string $target): void
    {
        $this->operations->run('quote.transition', ['admin', 'cashier'], function () use ($id, $target) {
            $quote = Quote::findOrFail($id);
            $permitted = match ($quote->status) {
                'draft' => ['accepted', 'rejected', 'cancelled', 'expired'],
                'accepted' => ['cancelled', 'expired'],
                default => [],
            };
            RuleViolation::ensure(in_array($target, $permitted, true), 'Transición de cotización no permitida.');
            if ($target === 'expired') {
                RuleViolation::ensure(! $quote->valid_until->isFuture(), 'La cotización sigue vigente.');
            }
            if ($target === 'accepted') {
                RuleViolation::ensure($quote->valid_until->isFuture() && $quote->quoteLines()->exists(), 'Se requiere cotización vigente con productos.');
            }
            $quote->update(['status' => $target]);
        });
    }
}
