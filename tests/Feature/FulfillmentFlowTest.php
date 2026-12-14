<?php

namespace Tests\Feature;

use App\FerreStock\Actor;
use App\FerreStock\Catalog;
use App\FerreStock\Inventory;
use App\FerreStock\Operation;
use App\FerreStock\SaleService;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\Dispatch;
use App\Models\Location;
use App\Models\LocationUser;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/** Recorre los escenarios de entrega con las cuentas que los usarían. */
class FulfillmentFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $cashier;

    private User $storeWorker;

    private User $warehouseWorker;

    private int $store;

    private int $warehouse;

    private int $customer;

    private int $hammer;

    private int $paint;

    private int $cement;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->user('admin');
        $this->cashier = $this->user('cashier');
        $this->storeWorker = $this->user('warehouse');
        $this->warehouseWorker = $this->user('warehouse');

        $this->asAdmin(function (): void {
            $catalog = app(Catalog::class);
            $stock = app(Inventory::class);
            $unit = $catalog->save(Unit::class, ['code' => 'UN', 'name' => 'Unidad', 'fractional' => false]);
            $this->store = $catalog->save(Location::class, ['code' => 'TDA', 'name' => 'Tienda Centro', 'kind' => 'store']);
            $this->warehouse = $catalog->save(Location::class, ['code' => 'BOD', 'name' => 'Bodega Norte', 'kind' => 'warehouse']);
            $this->customer = $catalog->save(Customer::class, ['code' => 'CLI', 'name' => 'Cliente Secreto', 'kind' => 'counter']);
            $catalog->save(LocationUser::class, ['location_id' => $this->store, 'user_id' => $this->storeWorker->id]);
            $catalog->save(LocationUser::class, ['location_id' => $this->warehouse, 'user_id' => $this->warehouseWorker->id]);
            foreach (['hammer' => 'Martillo', 'paint' => 'Pintura', 'cement' => 'Cemento'] as $property => $name) {
                $this->{$property} = $catalog->save(Product::class, ['sku' => strtoupper($property), 'name' => $name, 'price' => '10', 'unit_id' => $unit]);
                $stock->adjust($this->{$property}, $this->store, 'initial', 100, 'Inicial', "store.$property");
                $stock->adjust($this->{$property}, $this->warehouse, 'initial', 100, 'Inicial', "warehouse.$property");
            }
        });
        $this->actingAs($this->cashier);
        $this->post('/pos/caja/abrir', ['location_id' => $this->store, 'register' => '1', 'opening_cash' => '0', 'request_key' => 'open-test'])->assertSessionHasNoErrors();
    }

    public function test_immediate_sale_charges_delivers_and_leaves_nothing_pending(): void
    {
        [$sale, $lines] = $this->draft([$this->hammer => 2]);

        $this->charge($sale, ['immediate_allocations' => [$lines[$this->hammer] => [$this->store => 2]], 'cash' => '20'])
            ->assertSessionHasNoErrors()->assertRedirect('/pos');

        $dispatch = Dispatch::sole();
        $this->assertSame(['delivered', null], [$dispatch->status, $dispatch->queue_number]);
        $this->assertSame('delivered', Sale::findOrFail($sale)->fulfillment());
        $this->assertSame($this->cashier->id, (int) Delivery::sole()->created_by);
        $this->assertNotNull(Delivery::sole()->delivered_at);
        $this->assertSame(1, Payment::count());
        $this->assertBalance($this->hammer, $this->store, physical: '98.0000', reserved: '0.0000');
        $this->getJson("/api/turnos/$this->store")->assertExactJson(['data' => []]);
    }

    public function test_later_pickup_in_the_store_moves_through_every_state_until_the_ticket_is_validated(): void
    {
        [$sale, $lines] = $this->draft([$this->paint => 3]);
        $this->charge($sale, ['allocations' => [$lines[$this->paint] => [$this->store => 3]], 'cash' => '30'])->assertSessionHasNoErrors();
        $dispatch = Dispatch::sole();
        $this->assertBalance($this->paint, $this->store, physical: '100.0000', reserved: '3.0000', available: '97.0000');
        $this->assertTurns($this->store, [[1, 'pending']]);
        $code = $this->issueCode($dispatch, $this->cashier);

        $this->actingAs($this->storeWorker)->post("/despachos/$dispatch->id/preparar")->assertSessionHasNoErrors();
        $this->assertTurns($this->store, [[1, 'preparing']]);
        $this->post("/despachos/$dispatch->id/listo")->assertSessionHasNoErrors();
        $this->assertTurns($this->store, [[1, 'ready']]);

        $typed = strtolower(implode(' - ', str_split($code, 4)));
        $this->post('/despachos/validar', ['ticket_code' => $typed])->assertOk()->assertSee('Pintura')->assertSee('Pendiente 3.0000')->assertSee('Cliente: Cliente Secreto')->assertSee('qr-camara.js', false);
        $this->assertSame(0, Delivery::count());

        $this->post('/despachos/validar/confirmar', ['token' => $code, 'request_key' => 'hand', 'quantities' => [$dispatch->dispatchLines()->sole()->id => '3']])
            ->assertRedirect('/despachos/validar')->assertSessionHas('status', 'Entrega registrada. Entregado.')->assertSessionMissing('reissue');

        $this->assertSame('delivered', $dispatch->fresh()->status);
        $this->assertSame($this->storeWorker->id, (int) Delivery::sole()->created_by);
        $this->assertBalance($this->paint, $this->store, physical: '97.0000', reserved: '0.0000', available: '97.0000');
        $this->assertTurns($this->store, []);
    }

    public function test_external_warehouse_ticket_names_the_location_and_only_its_staff_can_validate_it(): void
    {
        [$sale, $lines] = $this->draft([$this->cement => 50]);
        $this->charge($sale, ['allocations' => [$lines[$this->cement] => [$this->warehouse => 50]], 'cash' => '500'])->assertSessionHasNoErrors();
        $dispatch = Dispatch::sole();

        $ticket = $this->actingAs($this->cashier)->post("/despachos/$dispatch->id/ticket")->assertOk()
            ->assertSee('Bodega Norte')->assertSee($dispatch->reference)->assertSee('no debes pagar nuevamente')
            ->assertSee('data-pickup-matrix', false)->assertSee('ticket.js', false)
            ->assertDontSee('Cliente Secreto')->assertDontSee('Cemento')->assertDontSee('500.00');
        preg_match('/data-ticket-code>([0-9A-Z-]+)</', $ticket->getContent(), $found);
        $code = str_replace('-', '', $found[1]);
        $this->assertStringNotContainsString($code, json_encode(session()->all()));

        $this->post('/despachos/validar', ['ticket_code' => $code])->assertForbidden();
        $this->actingAs($this->storeWorker)->post('/despachos/validar', ['ticket_code' => $code])->assertForbidden();
        $this->actingAs($this->warehouseWorker)->get('/despachos')->assertSee($dispatch->reference);
        $this->post("/despachos/$dispatch->id/preparar")->assertSessionHasNoErrors();
        $this->post("/despachos/$dispatch->id/listo")->assertSessionHasNoErrors();
        $this->post('/despachos/validar', ['ticket_code' => $code])->assertOk()->assertSee('Cemento');
        $this->post('/despachos/validar/confirmar', ['token' => $code, 'request_key' => 'w', 'quantities' => [$dispatch->dispatchLines()->sole()->id => '50']])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Payment::count());
        $this->assertBalance($this->cement, $this->warehouse, physical: '50.0000', reserved: '0.0000');
        $this->assertBalance($this->cement, $this->store, physical: '100.0000', reserved: '0.0000');
    }

    public function test_one_charge_combines_immediate_delivery_store_pickup_and_warehouse_pickup(): void
    {
        [$sale, $lines] = $this->draft([$this->hammer => 1, $this->paint => 2, $this->cement => 50]);
        $payload = [
            'immediate_allocations' => [$lines[$this->hammer] => [$this->store => 1], $lines[$this->paint] => [$this->store => ''], $lines[$this->cement] => [$this->store => '']],
            'allocations' => [$lines[$this->hammer] => [$this->store => '', $this->warehouse => ''], $lines[$this->paint] => [$this->store => 2], $lines[$this->cement] => [$this->warehouse => 50]],
            'cash' => '530', 'request_key' => 'mixed',
        ];

        $this->charge($sale, $payload)->assertSessionHasNoErrors();
        $this->charge($sale, $payload)->assertSessionHasNoErrors();

        $this->assertSame(1, Payment::count());
        $this->assertSame(1, Delivery::count());
        $this->assertSame(
            [[$this->store, 'delivered', null], [$this->store, 'pending', 1], [$this->warehouse, 'pending', 1]],
            Dispatch::orderBy('id')->get()->map(fn (Dispatch $d) => [$d->location_id, $d->status, $d->queue_number])->all(),
        );
        $this->assertSame('partial', Sale::findOrFail($sale)->fulfillment());
        $this->assertBalance($this->hammer, $this->store, physical: '99.0000', reserved: '0.0000');
        $this->assertBalance($this->paint, $this->store, physical: '100.0000', reserved: '2.0000', available: '98.0000');
        $this->assertBalance($this->cement, $this->warehouse, physical: '100.0000', reserved: '50.0000', available: '50.0000');
        $this->get('/ventas')->assertSee('Parcialmente entregada');
        $this->getJson("/api/ventas/$sale")->assertJsonPath('data.fulfillment', 'partial')->assertJsonCount(3, 'data.dispatches');

        foreach (Dispatch::where('status', 'pending')->get() as $dispatch) {
            $worker = $dispatch->location_id === $this->store ? $this->storeWorker : $this->warehouseWorker;
            $this->actingAs($worker)->post("/despachos/$dispatch->id/preparar")->assertSessionHasNoErrors();
            $this->post("/despachos/$dispatch->id/listo")->assertSessionHasNoErrors();
            $line = $dispatch->dispatchLines()->with('reservation')->sole();
            $this->post("/despachos/$dispatch->id/entregas", ['request_key' => "out.$dispatch->id", 'quantities' => [$line->id => $line->reservation->quantity]])
                ->assertSessionHasNoErrors();
        }

        $this->assertSame('delivered', Sale::findOrFail($sale)->fulfillment());
        $this->assertBalance($this->paint, $this->store, physical: '98.0000', reserved: '0.0000');
        $this->assertBalance($this->cement, $this->warehouse, physical: '50.0000', reserved: '0.0000');
    }

    public function test_one_line_can_be_taken_partly_now_and_partly_later(): void
    {
        [$sale, $lines] = $this->draft([$this->paint => 5]);

        $this->charge($sale, [
            'immediate_allocations' => [$lines[$this->paint] => [$this->store => 2]],
            'allocations' => [$lines[$this->paint] => [$this->store => 3]], 'cash' => '50',
        ])->assertSessionHasNoErrors();

        $line = SaleLine::findOrFail($lines[$this->paint]);
        $this->assertSame(['2.0000', 'partial'], [$line->delivered, Sale::findOrFail($sale)->fulfillment()]);
        $this->assertBalance($this->paint, $this->store, physical: '98.0000', reserved: '3.0000', available: '95.0000');
        $this->assertSame(1, Dispatch::where('status', 'pending')->sole()->queue_number);
    }

    #[TestWith(['immediate_allocations', 'warehouse', 1, false])]
    #[TestWith(['immediate_allocations', 'store', 2, false])]
    #[TestWith(['allocations', 'store', 101, false])]
    #[TestWith(['immediate_allocations', 'store', 1, true])]
    public function test_an_invalid_delivery_plan_charges_and_moves_nothing(string $field, string $place, int $quantity, bool $everythingNow): void
    {
        [$sale, $lines] = $this->draft([$this->hammer => $quantity === 101 ? 101 : 1]);

        $this->charge($sale, [$field => [$lines[$this->hammer] => [$this->{$place} => $quantity]], 'cash' => '2000'] + ($everythingNow ? ['immediate' => '1'] : []))
            ->assertSessionHasErrors('pos');

        $this->assertSame('draft', Sale::findOrFail($sale)->status);
        $this->assertSame([0, 0, 0], [Payment::count(), Dispatch::count(), Delivery::count()]);
        $this->assertBalance($this->hammer, $this->store, physical: '100.0000', reserved: '0.0000');
    }

    public function test_a_partial_delivery_revokes_the_code_and_a_new_one_covers_the_rest(): void
    {
        $dispatch = $this->readyWarehouseDispatch(5);
        $line = $dispatch->dispatchLines()->sole()->id;
        $code = $this->issueCode($dispatch, $this->warehouseWorker);
        $confirm = fn (string $token, int $quantity, string $key) => $this->actingAs($this->warehouseWorker)->from('/despachos/validar')
            ->post('/despachos/validar/confirmar', ['token' => $token, 'request_key' => $key, 'quantities' => [$line => $quantity]]);

        $confirm($code, 6, 'over')->assertSessionHasErrors('dispatch');
        $confirm($code, 2, 'first')->assertSessionHasNoErrors()->assertSessionHas('reissue', $dispatch->id);
        $this->get('/despachos/validar')->assertSee('Emitir nuevo código para lo pendiente');
        $confirm($code, 2, 'first')->assertSessionHasErrors(['dispatch' => 'Código inválido, vencido o revocado.']);
        $this->assertSame(1, Delivery::count());
        $this->assertBalance($this->cement, $this->warehouse, physical: '98.0000', reserved: '3.0000');

        $second = $this->issueCode($dispatch, $this->warehouseWorker);
        $this->assertNotSame($code, $second);
        $confirm($second, 3, 'rest')->assertSessionHasNoErrors();
        $this->assertSame('delivered', $dispatch->fresh()->status);
        $this->assertBalance($this->cement, $this->warehouse, physical: '95.0000', reserved: '0.0000');
    }

    public function test_unknown_expired_and_revoked_codes_are_rejected_without_being_kept_in_the_session(): void
    {
        $this->freezeTime();
        $dispatch = $this->readyWarehouseDispatch(5);
        $try = fn (string $code) => $this->actingAs($this->warehouseWorker)->from('/despachos/validar')->post('/despachos/validar', ['ticket_code' => $code]);
        $error = ['dispatch' => 'Código inválido, vencido o revocado.'];

        $try('0000-0000-0000-0000')->assertRedirect('/despachos/validar')->assertSessionHasErrors($error);
        $this->assertNull(session()->getOldInput('ticket_code'));

        $revoked = $this->issueCode($dispatch, $this->warehouseWorker);
        $this->actingAs($this->warehouseWorker)->delete("/despachos/$dispatch->id/ticket")->assertSessionHasNoErrors();
        $try($revoked)->assertSessionHasErrors($error);

        $expired = $this->issueCode($dispatch, $this->warehouseWorker);
        $this->travel(25)->hours();
        $try($expired)->assertSessionHasErrors($error);
        $this->assertSame(0, Delivery::count());
    }

    public function test_a_long_token_issued_before_the_short_code_is_still_accepted(): void
    {
        $dispatch = $this->readyWarehouseDispatch(5);
        $token = str_repeat('ab', 32);
        $this->asAdmin(fn () => app(Actor::class)->operation(fn () => $this->withWrite(
            fn () => $dispatch->update(['qr_token_hash' => hash('sha256', $token), 'qr_expires_at' => now()->addDay()]),
        )));

        $this->actingAs($this->warehouseWorker)->post('/despachos/validar', ['ticket_code' => $token])->assertOk()->assertSee('Cemento');
    }

    public function test_cashier_saves_a_quote_accepts_it_and_charges_it_with_mixed_delivery(): void
    {
        $this->actingAs($this->cashier)->post('/pos/cotizaciones', [
            'customer_id' => $this->customer, 'valid_until' => today()->addWeek()->toDateString(),
            'items' => [['product_id' => $this->paint, 'quantity' => 4]],
        ])->assertRedirect('/pos')->assertSessionHasNoErrors();
        $quote = Quote::sole();
        $this->get('/pos')->assertSee('Cotizaciones por aprobar');
        $this->post("/pos/cotizaciones/$quote->id/estado", ['status' => 'accepted'])->assertRedirect("/pos?quote=$quote->id");
        $line = $quote->quoteLines()->sole()->id;

        $this->post("/pos/cotizaciones/$quote->id/convertir", [
            'immediate_allocations' => [$line => [$this->store => 1]], 'allocations' => [$line => [$this->warehouse => 3]],
            'cash' => '40', 'request_key' => 'quote',
        ])->assertSessionHasNoErrors();

        $this->assertSame(['converted', 'partial'], [$quote->fresh()->status, Sale::sole()->fulfillment()]);
        $this->assertBalance($this->paint, $this->store, physical: '99.0000', reserved: '0.0000');
        $this->assertBalance($this->paint, $this->warehouse, physical: '100.0000', reserved: '3.0000');
    }

    public function test_api_quotes_and_charges_a_mixed_delivery_with_a_single_payment(): void
    {
        Sanctum::actingAs($this->cashier);
        $quote = $this->postJson('/api/pos/cotizaciones', [
            'customer_id' => $this->customer, 'valid_until' => today()->addWeek()->toDateString(),
            'items' => [['product_id' => $this->paint, 'quantity' => 4]],
        ])->assertCreated()->json('data');
        $this->postJson("/api/pos/cotizaciones/{$quote['id']}/estado", ['status' => 'accepted'])
            ->assertOk()->assertJsonPath('data.status', 'accepted');
        $line = $quote['quote_lines'][0]['id'];

        $receipt = $this->postJson("/api/pos/cotizaciones/{$quote['id']}/convertir", [
            'immediate_allocations' => [$line => [$this->store => 1]],
            'allocations' => [$line => [$this->store => 1, $this->warehouse => 2]], 'cash' => '40',
        ], ['Idempotency-Key' => 'api-mixed'])->assertOk()->json('data');

        $this->assertSame(['delivered', 'pending', 'pending'], array_column($receipt['dispatches'], 'status'));
        $this->assertSame(1, Payment::count());
        $this->assertBalance($this->paint, $this->store, physical: '99.0000', reserved: '1.0000');
        $this->assertBalance($this->paint, $this->warehouse, physical: '100.0000', reserved: '2.0000');
    }

    private function readyWarehouseDispatch(int $quantity): Dispatch
    {
        [$sale, $lines] = $this->draft([$this->cement => $quantity]);
        $this->asAdmin(fn () => app(SaleService::class)->confirm($sale, [$lines[$this->cement] => [$this->warehouse => $quantity]],
            [['method' => 'cash', 'applied' => $quantity * 10 .'.00']], 'ready'));
        $dispatch = Dispatch::where('sale_id', $sale)->sole();
        $this->actingAs($this->warehouseWorker)->post("/despachos/$dispatch->id/preparar")->assertSessionHasNoErrors();
        $this->post("/despachos/$dispatch->id/listo")->assertSessionHasNoErrors();

        return $dispatch;
    }

    /** @return array{0: int, 1: array<int, int>} venta y línea por producto */
    private function draft(array $quantities): array
    {
        $items = [];
        foreach ($quantities as $product => $quantity) {
            $items[] = ['product_id' => $product, 'quantity' => $quantity];
        }
        $sale = $this->asAdmin(fn () => app(SaleService::class)->draft($this->customer, $items));

        return [$sale, SaleLine::where('sale_id', $sale)->pluck('id', 'product_id')->all()];
    }

    private function charge(int $sale, array $payload): mixed
    {
        return $this->actingAs($this->cashier)->from("/pos?sale=$sale")
            ->post("/pos/$sale/confirmar", $payload + ['request_key' => "charge.$sale"]);
    }

    private function issueCode(Dispatch $dispatch, User $operator): string
    {
        $html = $this->actingAs($operator)->post("/despachos/$dispatch->id/ticket")->assertOk()->getContent();
        preg_match('/data-ticket-code>([0-9A-Z-]+)</', $html, $found);

        return str_replace('-', '', $found[1]);
    }

    private function assertTurns(int $location, array $turns): void
    {
        $name = $location === $this->store ? 'Tienda Centro' : 'Bodega Norte';

        $this->getJson("/api/turnos/$location")->assertExactJson(['data' => array_map(
            fn (array $turn) => ['number' => $turn[0], 'status' => $turn[1], 'location' => $name], $turns,
        )]);
    }

    private function assertBalance(int $product, int $location, string $physical, string $reserved, ?string $available = null): void
    {
        $balance = app(Inventory::class)->balance($product, $location);

        $this->assertSame([$physical, $reserved], [$balance->physical, $balance->reserved]);
        if ($available !== null) {
            $this->assertSame($available, Inventory::available($balance));
        }
    }

    private function withWrite(callable $work): mixed
    {
        return app(Operation::class)->run('test.legacy-token', ['admin'], fn () => $work());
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
