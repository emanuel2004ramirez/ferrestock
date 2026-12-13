<?php

namespace App\FerreStock;

use App\Events\PickupChanged;
use App\Models\Delivery;
use App\Models\DeliveryLine;
use App\Models\Dispatch;
use App\Models\DispatchLine;
use App\Models\Location;
use App\Models\ModelBase;
use App\Models\Product;
use App\Models\Reservation;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\User;

class DispatchService
{
    public function __construct(private Operation $operations, private Inventory $inventory, private Actor $actor) {}

    public function start(int $id): void
    {
        $this->transition($id, 'pending', 'preparing');
    }

    public function ready(int $id): void
    {
        $this->transition($id, 'preparing', 'ready');
    }

    private function transition(int $id, string $previous, string $next): void
    {
        $this->operations->run('dispatch.'.$next, ['admin', 'warehouse', 'cashier'], function () use ($id, $previous, $next) {
            $dispatch = Dispatch::findOrFail($id);
            $user = $this->authorize($dispatch);
            Catalog::active(Location::class, $dispatch->location_id);
            RuleViolation::ensure($dispatch->sale->status === 'confirmed' && $dispatch->status === $previous, 'La transición de despacho no está permitida.');
            $attributes = $next === 'preparing'
                ? ['prepared_by' => $user->id, 'prepared_at' => now()]
                : ['ready_at' => now()];
            $dispatch->update(['status' => $next] + $attributes);
            $this->notify($dispatch);
        });
    }

    public function deliver(int $id, array $quantities, string $key): int
    {
        return $this->operations->run('dispatch.deliver', ['admin', 'warehouse', 'cashier'], function () use ($id, $quantities) {
            $dispatch = Dispatch::findOrFail($id);
            Catalog::active(Location::class, $dispatch->location_id);
            RuleViolation::ensure($dispatch->sale->status === 'confirmed' && in_array($dispatch->status, ['ready', 'partial'], true), 'El despacho no está listo para entregar.');
            RuleViolation::ensure($quantities !== [], 'Indica cantidades para entregar.');
            $delivery = Delivery::create(['dispatch_id' => $id, 'delivered_at' => now()]);
            foreach ($quantities as $dispatchLine => $value) {
                $detail = $dispatch->dispatchLines()->find($dispatchLine);
                RuleViolation::ensure($detail !== null, 'La línea no pertenece al despacho.');
                $reservation = $detail->reservation;
                $line = $detail->saleLine;
                RuleViolation::ensure($line->sale_id === $dispatch->sale_id && $reservation->sale_line_id === $line->id
                    && $reservation->location_id === $dispatch->location_id, 'Reserva incompatible con el despacho.');
                $quantity = $this->inventory->quantity($line->product_id, $value);
                RuleViolation::ensure(Decimal::atLeast(self::pending($reservation), $quantity), 'La entrega supera lo pendiente.');
                $entry = DeliveryLine::create(['delivery_id' => $delivery->id, 'dispatch_line_id' => $detail->id, 'quantity' => $quantity]);
                $negative = Decimal::sub('0', $quantity);
                $this->inventory->apply($entry, 'delivery', $line->product_id, $dispatch->location_id, $quantity, $negative, $negative);
                $reservation->update(['consumed' => Decimal::add($reservation->consumed, $quantity)]);
                $line->update(['delivered' => Decimal::add($line->delivered, $quantity)]);
            }
            if ($dispatch->qr_token_hash && ! $dispatch->qr_revoked_at) {
                $dispatch->update(['qr_revoked_at' => now()]);
            }
            $this->refreshStatus($dispatch);
            $this->actor->audit($dispatch->getTable(), $id, 'delivered_items', metadata: ['delivery_id' => $delivery->id]);

            return $delivery->id;
        }, $key, [$id, $quantities], permission: fn () => $this->authorize(Dispatch::findOrFail($id)));
    }

    /**
     * Un despacho inmediato se cierra en la misma operación: no hace fila y por eso no recibe turno.
     */
    public function assign(Sale $sale, SaleLine $line, int $location, string $quantity, bool $immediate = false): Dispatch
    {
        Catalog::active(Location::class, $location);
        Catalog::active(Product::class, $line->product_id);
        $dispatch = $sale->dispatches()->where('location_id', $location)
            ->whereIn('status', ['pending', 'preparing', 'ready'])
            ->when($immediate, fn ($q) => $q->whereNull('queue_number'))->first();
        if ($dispatch?->status === 'ready') {
            $dispatch->update(['status' => 'preparing', 'ready_at' => null]);
            $this->notify($dispatch);
        }
        if (! $dispatch) {
            $day = $immediate ? null : now('America/Tegucigalpa')->toDateString();
            $last = $immediate ? null : Dispatch::withTrashed()->where(['location_id' => $location, 'queue_date' => $day])->orderByDesc('queue_number')->lockForUpdate()->value('queue_number');
            $public = bin2hex(random_bytes(24));
            $dispatch = Dispatch::create([
                'sale_id' => $sale->id, 'location_id' => $location, 'status' => 'pending',
                'queue_date' => $day, 'queue_number' => $immediate ? null : ($last ?? 0) + 1,
                'reference' => 'RET-'.strtoupper(bin2hex(random_bytes(8))), 'public_id' => $public,
            ]);
            $this->notify($dispatch);
        }
        $reservation = Reservation::create([
            'sale_line_id' => $line->id, 'product_id' => $line->product_id, 'location_id' => $location, 'quantity' => $quantity,
        ]);
        DispatchLine::create(['dispatch_id' => $dispatch->id, 'reservation_id' => $reservation->id, 'sale_line_id' => $line->id]);
        $this->inventory->apply($reservation, 'reserve', $line->product_id, $location, $quantity, reserved: $quantity);

        return $dispatch;
    }

    public function release(Reservation $reservation, string $quantity, ModelBase $origin): void
    {
        RuleViolation::ensure(Decimal::atLeast(self::pending($reservation), $quantity), 'La cantidad supera la reserva pendiente.');
        $reservation->update(['released' => Decimal::add($reservation->released, $quantity)]);
        $this->inventory->apply($origin, 'release', $reservation->product_id, $reservation->location_id, $quantity, reserved: Decimal::sub('0', $quantity));
        $this->refreshStatus($reservation->dispatchLine()->firstOrFail()->dispatch);
    }

    public static function pending(Reservation $reservation): string
    {
        return Decimal::sub(Decimal::sub($reservation->quantity, $reservation->consumed), $reservation->released);
    }

    private function refreshStatus(Dispatch $dispatch): void
    {
        $available = '0';
        $delivered = '0';
        foreach ($dispatch->dispatchLines()->with('reservation')->get() as $line) {
            $available = Decimal::add($available, self::pending($line->reservation));
            $delivered = Decimal::add($delivered, $line->reservation->consumed);
        }
        if (bccomp($available, '0', 4) === 0) {
            $dispatch->update(['closed_at' => now(), 'qr_revoked_at' => $dispatch->qr_revoked_at ?? ($dispatch->qr_token_hash ? now() : null), 'status' => bccomp($delivered, '0', 4) > 0 ? 'delivered' : 'cancelled']);
        } elseif (bccomp($delivered, '0', 4) > 0) {
            $dispatch->update(['status' => 'partial']);
        }
        if ($dispatch->wasChanged('status')) {
            $this->notify($dispatch);
        }
    }

    private function notify(Dispatch $dispatch): void
    {
        if ($dispatch->queue_number !== null) {
            event(new PickupChanged($dispatch->queue_number, $dispatch->status, $dispatch->location->name));
        }
    }

    private function authorize(Dispatch $dispatch): User
    {
        $location = $dispatch->location;

        return $this->actor->authorize(
            $location->kind === 'store' ? ['admin', 'warehouse', 'cashier'] : ['admin', 'warehouse'],
            $location->id,
        );
    }
}
