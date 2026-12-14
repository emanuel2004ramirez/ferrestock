<?php

namespace App\FerreStock;

use App\Models\Cancellation;
use App\Models\CancellationLine;
use App\Models\Customer;
use App\Models\Dispatch;
use App\Models\Location;
use App\Models\Quote;
use App\Models\Reservation;
use App\Models\Sale;
use App\Models\SaleLine;

class SaleService
{
    public function __construct(
        private Operation $operations,
        private Inventory $inventory,
        private LinePricing $pricing,
        private DispatchService $dispatch,
        private Payments $payments,
        private Actor $actor,
    ) {}

    public function draft(int $customer, array $lines, ?int $id = null): int
    {
        return $this->operations->run('sale.draft', ['admin', 'cashier'], function () use ($id, $customer, $lines) {
            Catalog::active(Customer::class, $customer);
            $sale = $id === null ? new Sale(['status' => 'draft']) : Sale::findOrFail($id);
            RuleViolation::ensure($sale->status === 'draft', 'Solo se puede editar una venta en borrador.');
            $sale->fill(['customer_id' => $customer])->save();
            foreach ($sale->saleLines()->lockForUpdate()->get() as $old) {
                $old->delete();
            }
            $current = [];
            foreach ($lines as $input) {
                $current[] = SaleLine::create($this->pricing->build($input) + ['sale_id' => $sale->id]);
            }
            $sale->update(['total' => $this->pricing->total($current)]);

            return $sale->id;
        });
    }

    /**
     * $allocations queda pendiente de retiro y $handover se entrega en este momento desde la tienda,
     * ambos como [línea => [ubicación => cantidad base]]. $immediate entrega toda la asignación.
     */
    public function confirm(int $id, array $allocations, array $payments, string $key, bool $immediate = false, array $handover = [], bool $requireCashShift = false): array
    {
        return $this->operations->run('sale.confirm', ['admin', 'cashier'], function () use ($id, $allocations, $payments, $immediate, $key, $handover, $requireCashShift) {
            return $this->confirmSale(Sale::findOrFail($id), $allocations, $payments, $immediate, $key, $handover, $requireCashShift);
        }, $key, $this->fingerprint($id, $allocations, $payments, $immediate, $handover));
    }

    public function convertQuote(int $id, array $allocations, array $payments, string $key, bool $immediate = false, array $handover = [], bool $requireCashShift = false): array
    {
        return $this->operations->run('quote.convert', ['admin', 'cashier'], function () use ($id, $allocations, $payments, $key, $immediate, $handover, $requireCashShift) {
            $quote = Quote::findOrFail($id);
            RuleViolation::ensure($quote->status === 'accepted' && $quote->valid_until->isFuture(), 'Se requiere una cotización aceptada y vigente.');
            $sale = Sale::create(['customer_id' => $quote->customer_id, 'quote_id' => $id, 'status' => 'draft']);
            $mapped = $now = [];
            foreach ($quote->quoteLines as $line) {
                RuleViolation::ensure(isset($allocations[$line->id]) || isset($handover[$line->id]), 'Falta asignar una línea cotizada.');
                $snapshot = $line->only(['product_id', 'presentation_id', 'product_sku', 'product_name', 'description', 'unit_label', 'factor', 'quantity', 'base_quantity', 'unit_price', 'discount', 'subtotal']);
                $sold = SaleLine::create($snapshot + ['sale_id' => $sale->id]);
                if (isset($allocations[$line->id])) {
                    $mapped[$sold->id] = $allocations[$line->id];
                }
                if (isset($handover[$line->id])) {
                    $now[$sold->id] = $handover[$line->id];
                }
            }
            RuleViolation::ensure(count($allocations) === count($mapped) && count($handover) === count($now)
                && $this->pricing->total($sale->saleLines) === $quote->total, 'Las asignaciones o el importe no coinciden con la cotización.');
            $result = $this->confirmSale($sale, $mapped, $payments, $immediate, $key, $now, $requireCashShift);
            $quote->update(['status' => 'converted']);

            return $result;
        }, $key, $this->fingerprint($id, $allocations, $payments, $immediate, $handover));
    }

    /** La entrega parcial inmediata solo se añade si se usa, para no invalidar claves ya registradas. */
    private function fingerprint(int $id, array $allocations, array $payments, bool $immediate, array $handover): array
    {
        return [$id, $allocations, $payments, $immediate, ...($handover === [] ? [] : [$handover])];
    }

    private function confirmSale(Sale $sale, array $allocations, array $payments, bool $immediate, string $key, array $handover, bool $requireCashShift): array
    {
        RuleViolation::ensure($sale->status === 'draft', 'La venta ya no se encuentra en borrador.');
        Catalog::active(Customer::class, $sale->customer_id);
        if ($immediate) {
            RuleViolation::ensure($handover === [], 'Entrega todo ahora o indica cantidades por producto, no ambas.');
            [$handover, $allocations] = [$allocations, []];
        }
        $lines = $sale->saleLines()->orderBy('id')->get();
        $assigned = [...array_keys($allocations), ...array_keys($handover)];
        RuleViolation::ensure($lines->isNotEmpty() && array_diff($assigned, $lines->modelKeys()) === []
            && array_diff($lines->modelKeys(), $assigned) === [], 'Asigna todas las líneas de una venta con productos.');
        // Las cantidades se comprueban antes de cobrar o entregar: la entrega inmediata no puede pasarse de lo vendido.
        foreach ($lines as $line) {
            $this->pricing->revalidate($line);
            $sum = '0';
            foreach ([$handover, $allocations] as $plan) {
                if (! array_key_exists($line->id, $plan)) {
                    continue;
                }
                RuleViolation::ensure(is_array($plan[$line->id]) && $plan[$line->id] !== [], 'Indica la asignación por ubicación.');
                foreach ($plan[$line->id] as $value) {
                    $sum = Decimal::add($sum, $this->inventory->quantity($line->product_id, $value));
                }
            }
            RuleViolation::ensure($sum === $line->base_quantity, 'La suma de reservas debe igualar lo vendido por línea.');
        }
        $sale->update(['total' => $this->pricing->total($lines), 'status' => 'confirmed', 'confirmed_at' => now()]);
        $change = $this->payments->record($sale, $payments, $requireCashShift);

        $dispatches = [];
        // Primero lo que el cliente se lleva: sus despachos se cierran antes de abrir los de retiro.
        foreach ([[$handover, true], [$allocations, false]] as [$plan, $now]) {
            $opened = [];
            foreach ($lines as $line) {
                if (! array_key_exists($line->id, $plan)) {
                    continue;
                }
                $locations = $plan[$line->id];
                ksort($locations);
                foreach ($locations as $location => $value) {
                    RuleViolation::ensure(is_int($location) && $location > 0, 'Ubicación de reserva inválida.');
                    $place = Catalog::active(Location::class, $location);
                    RuleViolation::ensure(! $now || $place->kind === 'store', 'La entrega inmediata corresponde a la tienda.');
                    $quantity = $this->inventory->quantity($line->product_id, $value);
                    $dispatch = $this->dispatch->assign($sale, $line, $place->id, $quantity, $now);
                    $opened[$dispatch->id] = $dispatch;
                }
            }
            foreach ($opened as $id => $dispatch) {
                if ($now) {
                    $this->handOver($sale, $id, $key);
                }
                $dispatches[$id] = [
                    'queue_number' => $dispatch->queue_number, 'queue_date' => $dispatch->queue_date, 'location_id' => $dispatch->location_id,
                    'reference' => $dispatch->reference, 'public_id' => $dispatch->public_id, 'status' => $now ? 'delivered' : $dispatch->status,
                ];
            }
        }
        $this->actor->audit($sale->getTable(), $sale->id, 'confirmed');

        return ['id' => $sale->id, 'number' => 'V-'.$sale->id, 'total' => $sale->total, 'change' => $change, 'dispatches' => $dispatches];
    }

    /** Entrega completa de un despacho recién creado, dentro de la misma operación del cobro. */
    private function handOver(Sale $sale, int $dispatchId, string $key): void
    {
        $this->dispatch->start($dispatchId);
        $this->dispatch->ready($dispatchId);
        $quantities = [];
        foreach (Dispatch::findOrFail($dispatchId)->dispatchLines()->with('reservation')->get() as $detail) {
            $quantities[$detail->id] = $detail->reservation->quantity;
        }
        $this->dispatch->deliver($dispatchId, $quantities, hash('sha256', "immediate:$sale->id:$dispatchId:$key"));
    }

    public function reassign(int $reservationId, int $destination, mixed $value, string $key): int
    {
        return $this->operations->run('sale.reassign', ['admin', 'cashier'], function () use ($reservationId, $destination, $value) {
            $reservation = Reservation::findOrFail($reservationId);
            $line = $reservation->saleLine;
            $sale = $line->sale;
            RuleViolation::ensure($sale->status === 'confirmed' && $reservation->location_id !== $destination, 'La reasignación requiere venta confirmada y otra ubicación.');
            $quantity = $this->inventory->quantity($line->product_id, $value);
            $this->dispatch->release($reservation, $quantity, $reservation);
            $dispatch = $this->dispatch->assign($sale, $line, $destination, $quantity);
            $this->actor->audit($sale->getTable(), $sale->id, 'reassigned', metadata: ['reservation_id' => $reservationId, 'dispatch_id' => $dispatch->id, 'quantity' => $quantity]);

            return $dispatch->id;
        }, $key, [$reservationId, $destination, $value]);
    }

    public function cancelPending(int $id, array $quantities, string $reason, string $key): int
    {
        return $this->operations->run('sale.cancel_pending', ['admin'], function () use ($id, $quantities, $reason) {
            $sale = Sale::findOrFail($id);

            return $this->cancel($sale, $quantities, $reason)->id;
        }, $key, [$id, $quantities, $reason]);
    }

    public function void(int $id, string $reason, string $key): int
    {
        return $this->operations->run('sale.void', ['admin'], function () use ($id, $reason) {
            $sale = Sale::findOrFail($id);
            RuleViolation::ensure($sale->status === 'confirmed' && ! $sale->saleLines()->where('delivered', '>', 0)->exists(), 'Una venta con entregas requiere cancelación de pendientes y devolución.');
            $quantities = [];
            foreach ($sale->saleLines()->with('reservations')->get() as $line) {
                foreach ($line->reservations as $reservation) {
                    $pending = DispatchService::pending($reservation);
                    if ($pending !== Decimal::ZERO) {
                        $quantities[$reservation->id] = $pending;
                    }
                }
            }
            $cancellation = $quantities ? $this->cancel($sale, $quantities, $reason) : null;
            $sale->update(['status' => 'voided', 'reason' => Catalog::reason($reason)]);

            return $cancellation?->id ?? 0;
        }, $key, [$id, $reason]);
    }

    private function cancel(Sale $sale, array $quantities, string $reason): Cancellation
    {
        RuleViolation::ensure($sale->status === 'confirmed' && $quantities !== [], 'Se requiere una venta confirmada con cantidades por cancelar.');
        $document = Cancellation::create(['sale_id' => $sale->id, 'reason' => Catalog::reason($reason)]);
        $credit = '0.00';
        foreach ($quantities as $reservationId => $value) {
            $reservation = Reservation::findOrFail($reservationId);
            $line = $reservation->saleLine;
            RuleViolation::ensure($line->sale_id === $sale->id, 'La reserva no pertenece a la venta.');
            $quantity = $this->inventory->quantity($line->product_id, $value);
            $item = CancellationLine::create(['cancellation_id' => $document->id, 'reservation_id' => $reservation->id, 'quantity' => $quantity]);
            $this->dispatch->release($reservation, $quantity, $item);
            $previous = Decimal::add($line->cancelled, ReturnService::returnedForSaleLine($line->id));
            $credit = bcadd($credit, $this->payments->credit($line->subtotal, $line->base_quantity, $previous, $quantity), 2);
            $line->update(['cancelled' => Decimal::add($line->cancelled, $quantity)]);
        }
        $this->payments->refund($sale, $document, $credit);

        return $document;
    }
}
