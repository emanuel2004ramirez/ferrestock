<?php

namespace Tests\Feature;

use App\FerreStock\Actor;
use App\FerreStock\Catalog;
use App\FerreStock\DispatchService;
use App\FerreStock\Inventory;
use App\FerreStock\SaleService;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\Dispatch;
use App\Models\Location;
use App\Models\LocationUser;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Refund;
use App\Models\Reservation;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\Stock;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SaleAdjustmentsHttpTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $cashier;

    private User $storeWorker;

    private User $warehouseWorker;

    private int $store;

    private int $warehouse;

    private int $product;

    private int $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->user('admin');
        $this->cashier = $this->user('cashier');
        $this->storeWorker = $this->user('warehouse');
        $this->warehouseWorker = $this->user('warehouse');

        $this->asAdmin(function (): void {
            $catalog = app(Catalog::class);
            $unit = $catalog->save(Unit::class, ['code' => 'UN', 'name' => 'Unidad', 'fractional' => false]);
            $this->product = $catalog->save(Product::class, ['sku' => 'CLAVO', 'name' => 'Clavo', 'price' => '10', 'unit_id' => $unit]);
            $this->store = $catalog->save(Location::class, ['code' => 'TDA', 'name' => 'Tienda', 'kind' => 'store']);
            $this->warehouse = $catalog->save(Location::class, ['code' => 'BOD', 'name' => 'Bodega', 'kind' => 'warehouse']);
            $this->customer = $catalog->save(Customer::class, ['code' => 'MOST', 'name' => 'Cliente', 'kind' => 'counter']);
            $catalog->save(LocationUser::class, ['location_id' => $this->store, 'user_id' => $this->storeWorker->id]);
            $catalog->save(LocationUser::class, ['location_id' => $this->warehouse, 'user_id' => $this->warehouseWorker->id]);
            app(Inventory::class)->adjust($this->product, $this->store, 'initial', 30, 'Inicial', 'initial.store');
            app(Inventory::class)->adjust($this->product, $this->warehouse, 'initial', 30, 'Inicial', 'initial.warehouse');
        });
    }

    public function test_pending_reservations_are_reassigned_by_cashier_without_touching_delivered_units(): void
    {
        $sale = $this->confirmedSale(6, [$this->store => 6]);
        $reservation = Reservation::where('location_id', $this->store)->sole();
        $this->deliverFromStore($sale, 2);

        $this->actingAsSanctum($this->warehouseWorker)->postJson("/api/ventas/$sale/reasignaciones", $this->move($reservation->id, 1), ['Idempotency-Key' => 'w'])->assertForbidden();
        $this->actingAsSanctum($this->cashier);
        $this->postJson("/api/ventas/$sale/reasignaciones", $this->move($reservation->id, 5), ['Idempotency-Key' => 'over'])->assertUnprocessable();
        $this->postJson("/api/ventas/$sale/reasignaciones", array_merge($this->move($reservation->id, 1), ['destination_id' => $this->store]), ['Idempotency-Key' => 'same'])->assertUnprocessable();
        $this->postJson("/api/ventas/$sale/reasignaciones", $this->move(999999, 1), ['Idempotency-Key' => 'missing'])->assertNotFound();

        $other = $this->confirmedSale(1, [$this->store => 1]);
        $this->postJson("/api/ventas/$other/reasignaciones", $this->move($reservation->id, 1), ['Idempotency-Key' => 'foreign'])->assertNotFound();

        $first = $this->postJson("/api/ventas/$sale/reasignaciones", $this->move($reservation->id, 3), ['Idempotency-Key' => 'move'])->assertCreated();
        $retry = $this->postJson("/api/ventas/$sale/reasignaciones", $this->move($reservation->id, 3), ['Idempotency-Key' => 'move'])->assertCreated();
        $this->assertSame($first->json('dispatch_id'), $retry->json('dispatch_id'));

        $this->assertSame(['6.0000', '2.0000', '3.0000'], [$reservation->fresh()->quantity, $reservation->fresh()->consumed, $reservation->fresh()->released]);
        $this->assertSame(2, Reservation::whereHas('saleLine', fn ($line) => $line->where('sale_id', $sale))->count());
        $this->assertSame('3.0000', Reservation::where('location_id', $this->warehouse)->sole()->quantity);
        $this->assertSame('pending', Dispatch::findOrFail($first->json('dispatch_id'))->status);
        $this->assertSame(['28.0000', '2.0000'], $this->balance($this->store));
        $this->assertSame(['30.0000', '3.0000'], $this->balance($this->warehouse));
    }

    public function test_sale_without_deliveries_is_voided_and_refunds_each_original_payment(): void
    {
        $sale = $this->confirmedSale(6, [$this->store => 6]);

        $this->actingAsSanctum($this->cashier)->postJson("/api/ventas/$sale/anular", ['reason' => 'x'], ['Idempotency-Key' => 'c'])->assertForbidden();
        $this->actingAsSanctum($this->admin);
        $this->postJson("/api/ventas/$sale/anular", [], ['Idempotency-Key' => 'noreason'])->assertJsonValidationErrors('reason');
        $this->postJson("/api/ventas/$sale/anular", ['reason' => 'Cliente desistió'])->assertJsonValidationErrors('request_key');

        $first = $this->postJson("/api/ventas/$sale/anular", ['reason' => 'Cliente desistió'], ['Idempotency-Key' => 'void'])->assertOk()->assertJson(['status' => 'voided']);
        $retry = $this->postJson("/api/ventas/$sale/anular", ['reason' => 'Cliente desistió'], ['Idempotency-Key' => 'void'])->assertOk();
        $this->assertSame($first->json('cancellation_id'), $retry->json('cancellation_id'));
        $this->postJson("/api/ventas/$sale/anular", ['reason' => 'Cliente desistió'], ['Idempotency-Key' => 'again'])->assertUnprocessable();

        $this->assertSame(['30.0000', '0.0000'], $this->balance($this->store));
        $refunds = Refund::orderBy('id')->get();
        $this->assertSame(['40.00', '20.00'], $refunds->pluck('amount')->map(fn ($amount) => bcadd((string) $amount, '0', 2))->all());
        $this->assertSame(Payment::orderBy('id')->pluck('id')->all(), $refunds->pluck('payment_id')->all());
        $this->assertSame(['40.00', '20.00'], collect($first->json('refunds'))->pluck('amount')->all());
        $show = $this->getJson("/api/ventas/$sale")->assertOk();
        $this->assertSame('Cliente desistió', $show->json('data.reason'));
        $this->assertFalse($show->json('data.actions.void'));
    }

    public function test_void_is_rejected_once_there_are_deliveries_and_pending_units_are_cancelled_instead(): void
    {
        $sale = $this->confirmedSale(6, [$this->store => 6]);
        $reservation = Reservation::where('location_id', $this->store)->sole();
        $this->deliverFromStore($sale, 2);

        $this->actingAsSanctum($this->admin);
        $this->postJson("/api/ventas/$sale/anular", ['reason' => 'Tarde'], ['Idempotency-Key' => 'void'])->assertUnprocessable();
        $this->assertSame('confirmed', Sale::findOrFail($sale)->status);

        $this->actingAsSanctum($this->cashier)->postJson("/api/ventas/$sale/cancelaciones", ['reason' => 'x', 'quantities' => [$reservation->id => '1']], ['Idempotency-Key' => 'c'])->assertForbidden();
        $this->actingAsSanctum($this->admin);
        $this->postJson("/api/ventas/$sale/cancelaciones", ['quantities' => [$reservation->id => '1']], ['Idempotency-Key' => 'noreason'])->assertJsonValidationErrors('reason');
        $this->postJson("/api/ventas/$sale/cancelaciones", ['reason' => 'x', 'quantities' => [$reservation->id => '5']], ['Idempotency-Key' => 'over'])->assertUnprocessable();
        $this->postJson("/api/ventas/$sale/cancelaciones", ['reason' => 'x', 'quantities' => ['abc' => '1']], ['Idempotency-Key' => 'nan'])->assertJsonValidationErrors('quantities');
        $other = $this->confirmedSale(1, [$this->store => 1]);
        $this->postJson("/api/ventas/$other/cancelaciones", ['reason' => 'x', 'quantities' => [$reservation->id => '1']], ['Idempotency-Key' => 'foreign'])->assertUnprocessable();

        $cancel = $this->postJson("/api/ventas/$sale/cancelaciones", ['reason' => 'Faltó stock', 'quantities' => [$reservation->id => '4']], ['Idempotency-Key' => 'cancel'])->assertCreated();
        $this->assertSame(['40.00'], collect($cancel->json('refunds'))->pluck('amount')->all());
        $this->postJson("/api/ventas/$sale/cancelaciones", ['reason' => 'Faltó stock', 'quantities' => [$reservation->id => '4']], ['Idempotency-Key' => 'cancel'])->assertCreated();
        $this->assertSame(1, Refund::whereNotNull('cancellation_id')->count());

        $line = SaleLine::where('sale_id', $sale)->sole();
        $this->assertSame(['2.0000', '4.0000'], [$line->delivered, $line->cancelled]);
        $this->assertSame('delivered', Dispatch::where('sale_id', $sale)->sole()->status);
        $this->assertSame(['28.0000', '1.0000'], $this->balance($this->store));
        $this->assertSame('confirmed', Sale::findOrFail($sale)->status);
        $show = $this->getJson("/api/ventas/$sale")->assertOk();
        $this->assertSame('Faltó stock', $show->json('data.cancellations.0.reason'));
        $this->assertSame('0.0000', $show->json('data.lines.0.pending'));
    }

    public function test_returns_split_fit_and_damaged_stock_and_link_refunds_to_original_payments(): void
    {
        $sale = $this->confirmedSale(5, [$this->store => 5], immediate: true);
        $delivery = Delivery::sole();
        $line = $delivery->deliveryLines()->sole()->id;
        $this->assertSame(['25.0000', '0.0000'], $this->balance($this->store));
        $item = fn (string $quantity, string $condition) => ['delivery_line_id' => $line, 'quantity' => $quantity, 'condition' => $condition];
        $body = fn (array $items, array $extra = []) => $extra + ['delivery_id' => $delivery->id, 'location_id' => $this->store, 'reason' => 'Producto devuelto', 'items' => $items];

        $this->actingAsSanctum($this->cashier)->postJson("/api/ventas/$sale/devoluciones", $body([$item('1', 'fit')]), ['Idempotency-Key' => 'c'])->assertForbidden();
        $this->actingAsSanctum($this->warehouseWorker)->postJson("/api/ventas/$sale/devoluciones", $body([$item('1', 'fit')]), ['Idempotency-Key' => 'w'])->assertForbidden();

        $this->actingAsSanctum($this->admin);
        $this->postJson("/api/ventas/$sale/devoluciones", $body([$item('1', 'broken')]), ['Idempotency-Key' => 'cond'])->assertJsonValidationErrors('items.0.condition');
        $this->postJson("/api/ventas/$sale/devoluciones", $body([$item('1', 'fit')], ['reason' => '']), ['Idempotency-Key' => 'reason'])->assertJsonValidationErrors('reason');
        $this->postJson("/api/ventas/$sale/devoluciones", $body([$item('6', 'fit')]), ['Idempotency-Key' => 'over'])->assertUnprocessable();

        $first = $this->postJson("/api/ventas/$sale/devoluciones", $body([$item('2', 'fit')]), ['Idempotency-Key' => 'r1'])->assertCreated();
        $this->assertSame([['payment_id' => $this->payment('cash'), 'amount' => '20.00']], $first->json('refunds'));
        $retry = $this->postJson("/api/ventas/$sale/devoluciones", $body([$item('2', 'fit')]), ['Idempotency-Key' => 'r1'])->assertCreated();
        $this->assertSame($first->json('return_id'), $retry->json('return_id'));
        $this->assertSame(['27.0000', '0.0000'], $this->balance($this->store));

        $smaller = $this->postJson("/api/ventas/$sale/devoluciones", $body([$item('1', 'fit')], ['refund' => '5.00']), ['Idempotency-Key' => 'r2'])->assertCreated();
        $this->assertSame([['payment_id' => $this->payment('cash'), 'amount' => '5.00']], $smaller->json('refunds'));

        $this->postJson("/api/ventas/$sale/devoluciones", $body([$item('3', 'fit')]), ['Idempotency-Key' => 'r3'])->assertUnprocessable();
        $this->postJson("/api/ventas/$sale/devoluciones", $body([$item('2', 'damaged')], ['refund' => '25.00']), ['Idempotency-Key' => 'r4'])->assertUnprocessable();
        $this->assertSame(['28.0000', '0.0000'], $this->balance($this->store));

        $damaged = $this->postJson("/api/ventas/$sale/devoluciones", $body([$item('2', 'damaged')]), ['Idempotency-Key' => 'r5'])->assertCreated();
        $this->assertSame(
            [['payment_id' => $this->payment('cash'), 'amount' => '5.00'], ['payment_id' => $this->payment('card'), 'amount' => '15.00']],
            $damaged->json('refunds'),
        );
        $this->assertSame(['30.0000', '0.0000'], $this->balance($this->store));
        $this->assertSame('2.0000', Stock::where(['product_id' => $this->product, 'location_id' => $this->store])->sole()->damaged);
        $this->postJson("/api/ventas/$sale/devoluciones", $body([$item('1', 'fit')]), ['Idempotency-Key' => 'r6'])->assertUnprocessable();

        $paid = Payment::orderBy('id')->get();
        $this->assertSame(['30.00', '20.00'], $paid->pluck('applied')->map(fn ($a) => bcadd((string) $a, '0', 2))->all());
        $this->assertSame('45.00', Refund::all()->reduce(fn ($sum, $refund) => bcadd($sum, (string) $refund->amount, 2), '0.00'));
        $this->assertTrue($paid->every(fn (Payment $payment) => bccomp($payment->refunds->reduce(fn ($sum, $refund) => bcadd($sum, (string) $refund->amount, 2), '0.00'), $payment->applied, 2) <= 0));
    }

    public function test_history_survives_returns_and_cancellations(): void
    {
        $sale = $this->confirmedSale(5, [$this->store => 5], immediate: true);
        $delivery = Delivery::sole();
        $line = $delivery->deliveryLines()->sole()->id;
        $this->actingAsSanctum($this->admin)->postJson("/api/ventas/$sale/devoluciones", [
            'delivery_id' => $delivery->id, 'location_id' => $this->store, 'reason' => 'Defecto',
            'items' => [['delivery_line_id' => $line, 'quantity' => '2', 'condition' => 'damaged']],
        ], ['Idempotency-Key' => 'r'])->assertCreated();

        $saleLine = SaleLine::where('sale_id', $sale)->sole();
        $this->assertSame('5.0000', $saleLine->delivered);
        $this->assertSame('5.0000', $delivery->deliveryLines()->sole()->quantity);
        $this->assertSame('50.00', bcadd((string) Sale::findOrFail($sale)->total, '0', 2));
        $this->assertSame('confirmed', Sale::findOrFail($sale)->status);

        $data = $this->getJson("/api/ventas/$sale")->assertOk()->json('data');
        $this->assertSame(['sold' => '5.0000', 'delivered' => '5.0000', 'returned' => '2.0000', 'pending' => '0.0000'], collect($data['lines'][0])->only(['sold', 'delivered', 'returned', 'pending'])->all());
        $this->assertSame(['delivered' => '5.0000', 'returned' => '2.0000', 'returnable' => '3.0000'], collect($data['deliveries'][0]['lines'][0])->only(['delivered', 'returned', 'returnable'])->all());
        $this->assertSame('Defecto', $data['returns'][0]['reason']);
        $this->assertSame('damaged', $data['returns'][0]['lines'][0]['condition']);
        $this->assertSame('20.00', $data['returns'][0]['refunds'][0]['amount']);
        $this->assertSame(['30.00', '20.00'], collect($data['payments'])->pluck('applied')->all());
        $this->assertSame(['20.00', '0.00'], collect($data['payments'])->pluck('refunded')->all());
        $this->assertTrue($data['actions']['return']);
        $this->assertFalse($data['actions']['void']);
    }

    public function test_returns_reject_lines_and_deliveries_from_other_sales(): void
    {
        $first = $this->confirmedSale(2, [$this->store => 2], immediate: true);
        $second = $this->confirmedSale(2, [$this->store => 2], immediate: true);
        $deliveryOf = fn (int $sale) => Delivery::whereHas('dispatch', fn ($dispatch) => $dispatch->where('sale_id', $sale))->sole();
        $firstLine = $deliveryOf($first)->deliveryLines()->sole()->id;

        $this->actingAsSanctum($this->admin);
        $body = ['location_id' => $this->store, 'reason' => 'x', 'items' => [['delivery_line_id' => $firstLine, 'quantity' => '1', 'condition' => 'fit']]];
        $this->postJson("/api/ventas/$second/devoluciones", $body + ['delivery_id' => $deliveryOf($second)->id], ['Idempotency-Key' => 'line'])->assertUnprocessable();
        $this->postJson("/api/ventas/$second/devoluciones", $body + ['delivery_id' => $deliveryOf($first)->id], ['Idempotency-Key' => 'delivery'])->assertNotFound();
        $this->assertSame(0, Refund::count());
    }

    public function test_web_pages_show_only_the_adjustments_each_role_may_perform(): void
    {
        $sale = $this->confirmedSale(5, [$this->store => 5]);

        $this->actingAs($this->admin)->get('/ventas')->assertOk()->assertSee("V-$sale");
        $this->actingAs($this->admin)->get('/ventas?q=zzz', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSee('Sin ventas');
        $this->actingAs($this->admin)->get("/ventas/$sale")->assertOk()->assertSee('Reasignar')->assertSee('Cancelar unidades pendientes')->assertSee('Anular venta');
        $this->actingAs($this->cashier)->get("/ventas/$sale")->assertOk()->assertSee('Reasignar')->assertDontSee('Anular venta')->assertDontSee('Cancelar unidades pendientes');
        $this->actingAs($this->warehouseWorker)->get("/ventas/$sale")->assertForbidden();
        $this->actingAs($this->cashier)->post("/ventas/$sale/anular", ['request_key' => 'k', 'reason' => 'x'])->assertForbidden();

        $reservation = Reservation::sole();
        $this->actingAs($this->cashier)->post("/ventas/$sale/reasignaciones", ['request_key' => 'w1', 'reservation_id' => $reservation->id, 'destination_id' => $this->warehouse, 'quantity' => '9'])
            ->assertSessionHasErrors('sale');
        $this->actingAs($this->cashier)->post("/ventas/$sale/reasignaciones", ['request_key' => 'w2', 'reservation_id' => $reservation->id, 'destination_id' => $this->warehouse, 'quantity' => '2'])
            ->assertRedirect("/ventas/$sale")->assertSessionHas('status');
        $this->actingAs($this->admin)->post("/ventas/$sale/anular", ['request_key' => 'w3', 'reason' => 'Error de captura'])->assertRedirect("/ventas/$sale");
        $this->assertSame('voided', Sale::findOrFail($sale)->status);
        $this->actingAs($this->admin)->get("/ventas/$sale")->assertOk()->assertSee('Error de captura')->assertDontSee('Cancelar unidades pendientes');
    }

    private function confirmedSale(int $quantity, array $allocation, bool $immediate = false): int
    {
        return $this->asAdmin(function () use ($quantity, $allocation, $immediate): int {
            $sales = app(SaleService::class);
            $sale = $sales->draft($this->customer, [['product_id' => $this->product, 'quantity' => $quantity]]);
            $line = SaleLine::where('sale_id', $sale)->sole();
            $total = $quantity * 10;
            $payments = $total > 20
                ? [['method' => 'cash', 'applied' => ($total - 20).'.00'], ['method' => 'card', 'applied' => '20.00']]
                : [['method' => 'cash', 'applied' => $total.'.00']];
            $sales->confirm($sale, [$line->id => $allocation], $payments, 'confirm.'.$sale, $immediate);

            return $sale;
        });
    }

    private function deliverFromStore(int $sale, int $quantity): void
    {
        $dispatch = Dispatch::where(['sale_id' => $sale, 'location_id' => $this->store])->sole();
        $this->actingAsSanctum($this->storeWorker);
        $this->postJson("/api/despachos/$dispatch->id/preparar")->assertOk();
        $this->postJson("/api/despachos/$dispatch->id/listo")->assertOk();
        $this->postJson("/api/despachos/$dispatch->id/entregas", ['quantities' => [$dispatch->dispatchLines()->sole()->id => (string) $quantity]], ['Idempotency-Key' => 'deliver.'.$sale])->assertCreated();
        $this->assertSame(DispatchService::pending($dispatch->dispatchLines()->sole()->reservation->fresh()), bcsub((string) $dispatch->dispatchLines()->sole()->reservation->quantity, (string) $quantity, 4));
    }

    /**
     * @return array<string, mixed>
     */
    private function move(int $reservation, int $quantity): array
    {
        return ['reservation_id' => $reservation, 'destination_id' => $this->warehouse, 'quantity' => (string) $quantity];
    }

    private function payment(string $method): int
    {
        return Payment::where('method', $method)->sole()->id;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function balance(int $location): array
    {
        $stock = app(Inventory::class)->balance($this->product, $location);

        return [bcadd((string) $stock->physical, '0', 4), bcadd((string) $stock->reserved, '0', 4)];
    }

    private function actingAsSanctum(User $user): static
    {
        Sanctum::actingAs($user);

        return $this;
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role, 'active' => true]);
    }

    private function asAdmin(callable $work): mixed
    {
        return app(Actor::class)->as($this->admin, 'console', $work);
    }
}
