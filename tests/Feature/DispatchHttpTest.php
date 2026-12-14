<?php

namespace Tests\Feature;

use App\FerreStock\Actor;
use App\FerreStock\Catalog;
use App\FerreStock\Inventory;
use App\FerreStock\SaleService;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\Dispatch;
use App\Models\Location;
use App\Models\LocationUser;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DispatchHttpTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $cashier;

    private User $storeWorker;

    private User $warehouseWorker;

    private User $outsider;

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
        $this->outsider = $this->user('warehouse');

        $this->asAdmin(function (): void {
            $catalog = app(Catalog::class);
            $unit = $catalog->save(Unit::class, ['code' => 'UN', 'name' => 'Unidad', 'fractional' => false]);
            $this->product = $catalog->save(Product::class, ['sku' => 'CLAVO', 'name' => 'Clavo', 'price' => '10', 'unit_id' => $unit]);
            $this->store = $catalog->save(Location::class, ['code' => 'TDA', 'name' => 'Tienda', 'kind' => 'store']);
            $this->warehouse = $catalog->save(Location::class, ['code' => 'BOD', 'name' => 'Bodega', 'kind' => 'warehouse']);
            $this->customer = $catalog->save(Customer::class, ['code' => 'MOST', 'name' => 'Cliente Secreto', 'kind' => 'counter']);
            $catalog->save(LocationUser::class, ['location_id' => $this->store, 'user_id' => $this->storeWorker->id]);
            $catalog->save(LocationUser::class, ['location_id' => $this->warehouse, 'user_id' => $this->warehouseWorker->id]);
            app(Inventory::class)->adjust($this->product, $this->store, 'initial', 30, 'Inicial', 'initial.store');
            app(Inventory::class)->adjust($this->product, $this->warehouse, 'initial', 10, 'Inicial', 'initial.warehouse');
        });
    }

    public function test_queue_is_scoped_by_role_and_assigned_location_and_filters_and_paginates(): void
    {
        [$store, $warehouse] = $this->splitSale(3, 4);

        $names = fn (User $user, string $query = '') => collect($this->actingAsSanctum($user)->getJson('/api/despachos'.$query)->assertOk()->json('data'))->pluck('location.name')->sort()->values()->all();
        $this->assertSame(['Bodega', 'Tienda'], $names($this->admin));
        $this->assertSame(['Tienda'], $names($this->cashier));
        $this->assertSame(['Tienda'], $names($this->storeWorker));
        $this->assertSame(['Bodega'], $names($this->warehouseWorker));
        $this->assertSame([], $names($this->outsider));

        $this->actingAsSanctum($this->outsider)->getJson("/api/despachos?location_id=$this->warehouse")->assertForbidden();
        $this->actingAsSanctum($this->storeWorker)->getJson("/api/despachos?location_id=$this->warehouse")->assertForbidden();

        $this->actingAsSanctum($this->admin);
        $this->getJson("/api/despachos?q=$warehouse->reference")->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $warehouse->id);
        $this->getJson("/api/despachos?q=$store->reference&status=ready")->assertJsonCount(0, 'data');
        $this->getJson('/api/despachos?status=pending')->assertJsonCount(2, 'data')
            ->assertJsonStructure(['data' => [['id', 'reference', 'status', 'queue_number', 'location' => ['id', 'name'], 'lines' => [['id', 'pending']]]], 'links', 'meta'])
            ->assertJsonMissingPath('data.0.public_id');
        $this->getJson('/api/despachos?status=cancelled')->assertUnprocessable();
        $this->getJson('/api/despachos?page=0')->assertUnprocessable();
    }

    public function test_web_queue_renders_the_page_a_partial_and_requires_login(): void
    {
        [$store, $warehouse] = $this->splitSale(3, 4);

        $this->get('/despachos')->assertRedirect('/login');
        $this->actingAs($this->admin)->get('/despachos')->assertOk()->assertSee('Cola de despachos')->assertSee('Preparar');
        $this->get('/despachos?location_id='.$this->warehouse, ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertDontSee('<html', false)->assertSee($warehouse->reference)->assertDontSee($store->reference);
        $this->actingAs($this->outsider)->get('/despachos?location_id='.$this->warehouse)->assertForbidden();
    }

    public function test_preparation_and_delivery_respect_the_location_of_each_dispatch(): void
    {
        [$store, $warehouse] = $this->splitSale(3, 4);

        $this->actingAsSanctum($this->cashier)->postJson("/api/despachos/$warehouse->id/preparar")->assertForbidden();
        $this->actingAsSanctum($this->warehouseWorker)->postJson("/api/despachos/$store->id/preparar")->assertForbidden();
        $this->actingAsSanctum($this->outsider)->postJson("/api/despachos/$store->id/preparar")->assertForbidden();
        $this->assertSame(['pending', 'pending'], [$store->fresh()->status, $warehouse->fresh()->status]);

        $this->actingAsSanctum($this->storeWorker)->postJson("/api/despachos/$store->id/preparar")->assertOk()->assertJsonPath('status', 'preparing');
        $this->postJson("/api/despachos/$store->id/entregas", ['request_key' => 'early', 'quantities' => [$this->lineOf($store) => 1]])->assertUnprocessable();
        $this->postJson("/api/despachos/$store->id/listo")->assertOk()->assertJsonPath('status', 'ready');
        $this->postJson("/api/despachos/$store->id/preparar")->assertUnprocessable();

        $this->actingAsSanctum($this->cashier);
        $this->postJson("/api/despachos/$store->id/entregas", ['request_key' => 'ok', 'quantities' => [$this->lineOf($store) => 3]])->assertCreated();
        $this->assertSame('delivered', $store->fresh()->status);
        $this->postJson("/api/despachos/$store->id/entregas", ['request_key' => 'gone', 'quantities' => [$this->lineOf($store) => 1]])->assertUnprocessable();
        $this->postJson("/api/despachos/$warehouse->id/entregas", ['request_key' => 'no', 'quantities' => [$this->lineOf($warehouse) => 1]])->assertForbidden();
        $this->assertSame(1, Delivery::count());
    }

    public function test_a_sale_split_between_store_and_warehouse_is_delivered_independently(): void
    {
        [$store, $warehouse] = $this->splitSale(3, 4);
        $sale = Sale::sole();
        $this->assertNotSame($store->queue_number, null);
        $this->assertSame(['3.0000', '4.0000'], [$this->reserved($this->store), $this->reserved($this->warehouse)]);

        $this->prepare($store, $this->storeWorker);
        $this->prepare($warehouse, $this->warehouseWorker);

        $this->actingAsSanctum($this->storeWorker)->postJson("/api/despachos/$store->id/entregas", ['request_key' => 'store', 'quantities' => [$this->lineOf($store) => 3]])->assertCreated();
        $this->assertSame(['delivered', 'ready'], [$store->fresh()->status, $warehouse->fresh()->status]);
        $this->assertSame('3.0000', $sale->saleLines()->sole()->delivered);

        $this->actingAsSanctum($this->warehouseWorker);
        $this->postJson("/api/despachos/$warehouse->id/entregas", ['request_key' => 'wh.1', 'quantities' => [$this->lineOf($warehouse) => 1]])->assertCreated()->assertJsonPath('status', 'partial');
        $this->postJson("/api/despachos/$warehouse->id/entregas", ['request_key' => 'wh.2', 'quantities' => [$this->lineOf($warehouse) => 3]])->assertCreated()->assertJsonPath('status', 'delivered');

        $this->assertSame('7.0000', $sale->saleLines()->sole()->fresh()->delivered);
        $this->assertSame(['27.0000', '0.0000'], [$this->physical($this->store), $this->reserved($this->store)]);
        $this->assertSame(['6.0000', '0.0000'], [$this->physical($this->warehouse), $this->reserved($this->warehouse)]);
        $this->assertSame(3, Delivery::count());
    }

    public function test_a_line_from_another_dispatch_cannot_be_delivered(): void
    {
        [$store, $warehouse] = $this->splitSale(3, 4);
        $this->prepare($store, $this->storeWorker);
        $this->prepare($warehouse, $this->warehouseWorker);

        $this->actingAsSanctum($this->admin);
        $this->postJson("/api/despachos/$store->id/entregas", ['request_key' => 'foreign', 'quantities' => [$this->lineOf($warehouse) => 1]])
            ->assertUnprocessable();
        $this->postJson("/api/despachos/$store->id/entregas", ['request_key' => 'mixed', 'quantities' => [$this->lineOf($store) => 1, $this->lineOf($warehouse) => 1]])
            ->assertUnprocessable();
        $this->postJson("/api/despachos/$store->id/entregas", ['request_key' => 'missing', 'quantities' => [999999 => 1]])->assertUnprocessable();

        $this->assertSame(0, Delivery::count());
        $this->assertSame(['30.0000', '3.0000'], [$this->physical($this->store), $this->reserved($this->store)]);
        $this->assertSame(['10.0000', '4.0000'], [$this->physical($this->warehouse), $this->reserved($this->warehouse)]);
    }

    public function test_over_delivery_is_rejected_without_changing_stock(): void
    {
        [$store] = $this->splitSale(3, 4);
        $this->prepare($store, $this->storeWorker);
        $line = $this->lineOf($store);

        $this->actingAsSanctum($this->cashier);
        $this->postJson("/api/despachos/$store->id/entregas", ['request_key' => 'over', 'quantities' => [$line => 4]])->assertUnprocessable();
        $this->postJson("/api/despachos/$store->id/entregas", ['request_key' => 'zero', 'quantities' => [$line => 0]])->assertUnprocessable()->assertJsonValidationErrors('quantities');
        $this->postJson("/api/despachos/$store->id/entregas", ['request_key' => 'fraction', 'quantities' => [$line => 1.5]])->assertUnprocessable();
        $this->postJson("/api/despachos/$store->id/entregas", ['request_key' => 'word', 'quantities' => [$line => 'dos']])->assertUnprocessable()->assertJsonValidationErrors('quantities.'.$line);
        $this->assertSame(0, Delivery::count());

        $this->postJson("/api/despachos/$store->id/entregas", ['request_key' => 'first', 'quantities' => [$line => 2]])->assertCreated()->assertJsonPath('status', 'partial');
        $this->postJson("/api/despachos/$store->id/entregas", ['request_key' => 'second', 'quantities' => [$line => 2]])->assertUnprocessable();
        $this->assertSame(['28.0000', '1.0000'], [$this->physical($this->store), $this->reserved($this->store)]);
        $this->assertSame('partial', $store->fresh()->status);
    }

    public function test_retrying_a_delivery_with_the_same_key_does_not_deliver_twice(): void
    {
        [$store] = $this->splitSale(3, 4);
        $this->prepare($store, $this->storeWorker);
        $line = $this->lineOf($store);
        $this->actingAsSanctum($this->cashier);

        $first = $this->postJson("/api/despachos/$store->id/entregas", ['quantities' => [$line => 1]], ['Idempotency-Key' => 'retry-1'])->assertCreated()->json('delivery_id');
        $again = $this->postJson("/api/despachos/$store->id/entregas", ['quantities' => [$line => 1]], ['Idempotency-Key' => 'retry-1'])->assertCreated()->json('delivery_id');

        $this->assertSame($first, $again);
        $this->assertSame(1, Delivery::count());
        $this->assertSame(['29.0000', '2.0000'], [$this->physical($this->store), $this->reserved($this->store)]);
        $this->postJson("/api/despachos/$store->id/entregas", ['quantities' => [$line => 2]], ['Idempotency-Key' => 'retry-1'])->assertUnprocessable();
        $this->assertSame(1, Delivery::count());
        $this->postJson("/api/despachos/$store->id/entregas", ['quantities' => [$line => 1]])->assertUnprocessable()->assertJsonValidationErrors('request_key');
    }

    public function test_web_delivery_form_registers_the_delivery_and_shows_errors(): void
    {
        [$store] = $this->splitSale(3, 4);
        $this->prepare($store, $this->storeWorker);
        $line = $this->lineOf($store);
        $this->actingAs($this->cashier);

        $this->get('/despachos')->assertSee('Registrar entrega')->assertSee('quantities['.$line.']', false);
        $this->from('/despachos')->post("/despachos/$store->id/entregas", ['request_key' => 'web.over', 'quantities' => [$line => 9]])
            ->assertRedirect('/despachos')->assertSessionHasErrors('dispatch');
        $this->from('/despachos')->post("/despachos/$store->id/entregas", ['request_key' => 'web.blank', 'quantities' => [$line => '']])
            ->assertSessionHasErrors('quantities');
        $this->from('/despachos')->post("/despachos/$store->id/entregas", ['request_key' => 'web.ok', 'quantities' => [$line => 3]])
            ->assertRedirect('/despachos')->assertSessionHas('status', 'Entrega registrada.');
        $this->assertSame('delivered', $store->fresh()->status);
    }

    public function test_pos_immediate_delivery_closes_the_dispatch_and_is_idempotent(): void
    {
        $sale = $this->draftSale(2);
        $line = SaleLine::where('sale_id', $sale)->sole();
        $payload = ['allocations' => [$line->id => [$this->store => 2]], 'request_key' => 'pos.now', 'cash' => '20', 'immediate' => '1'];

        $this->actingAs($this->cashier);
        $this->post('/pos/caja/abrir', ['location_id' => $this->store, 'register' => '1', 'opening_cash' => '0', 'request_key' => 'open-test'])->assertSessionHasNoErrors();
        $this->post("/pos/$sale/confirmar", $payload)->assertRedirect()->assertSessionHas('receipt.dispatches', fn (array $dispatches) => collect($dispatches)->every(fn (array $d) => $d['status'] === 'delivered'));
        $this->post("/pos/$sale/confirmar", $payload)->assertRedirect();

        $dispatch = Dispatch::where('sale_id', $sale)->sole();
        $this->assertSame('delivered', $dispatch->status);
        $this->assertSame(1, Delivery::count());
        $this->assertSame(['28.0000', '0.0000'], [$this->physical($this->store), $this->reserved($this->store)]);
        $this->get('/pos')->assertSee('Ticket público')->assertSee('Entregado');
    }

    public function test_pos_without_immediate_leaves_the_dispatch_pending_and_immediate_is_store_only(): void
    {
        $sale = $this->draftSale(2);
        $line = SaleLine::where('sale_id', $sale)->sole();
        $this->actingAs($this->cashier);

        $this->post('/pos/caja/abrir', ['location_id' => $this->store, 'register' => '1', 'opening_cash' => '0', 'request_key' => 'open-test'])->assertSessionHasNoErrors();
        $this->post("/pos/$sale/confirmar", ['allocations' => [$line->id => [$this->warehouse => 2]], 'request_key' => 'pos.wh', 'cash' => '20', 'immediate' => '1'])
            ->assertSessionHasErrors('pos');
        $this->assertSame('draft', Sale::findOrFail($sale)->status);
        $this->assertSame(0, Dispatch::count());

        $this->post("/pos/$sale/confirmar", ['allocations' => [$line->id => [$this->store => 2]], 'request_key' => 'pos.later', 'cash' => '20'])->assertRedirect();
        $this->assertSame('pending', Dispatch::sole()->status);
        $this->assertSame(0, Delivery::count());
    }

    public function test_pos_immediate_delivery_through_the_api(): void
    {
        $sale = $this->draftSale(1);
        $line = SaleLine::where('sale_id', $sale)->sole();
        $this->actingAsSanctum($this->cashier);

        $body = ['allocations' => [$line->id => [$this->store => 1]], 'cash' => '10', 'immediate' => true];
        $this->postJson("/api/pos/$sale/confirmar", $body, ['Idempotency-Key' => 'api.now'])->assertOk()->assertJsonPath('data.dispatches.'.Dispatch::sole()->id.'.status', 'delivered');
        $this->assertSame('delivered', Dispatch::sole()->status);
        $this->postJson("/api/pos/$sale/confirmar", ['immediate' => 'quizá'] + $body, ['Idempotency-Key' => 'api.bad'])->assertUnprocessable()->assertJsonValidationErrors('immediate');
    }

    public function test_public_ticket_exposes_only_pickup_data(): void
    {
        [$store] = $this->splitSale(3, 4);
        $public = $store->public_id;

        $web = $this->get("/ticket/$public")->assertOk()
            ->assertSee($store->reference)->assertSee('Pendiente')
            ->assertDontSee('Cliente Secreto')->assertDontSee('V-')->assertDontSee('Clavo')->assertSee('Tienda')->assertDontSee($public)->assertDontSee('Bodega')
            ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertStringNotContainsString('qr', strtolower($web->getContent()));

        $this->getJson("/api/tickets/$public")->assertOk()->assertExactJson(['data' => ['reference' => $store->reference, 'status' => 'pending', 'location' => 'Tienda', 'number' => 1]]);

        $this->prepare($store, $this->storeWorker);
        $this->getJson("/api/tickets/$public")->assertExactJson(['data' => ['reference' => $store->reference, 'status' => 'ready', 'location' => 'Tienda', 'number' => 1]]);
        $this->get("/ticket/$public")->assertSee('Listo para retirar');
    }

    public function test_public_ticket_rejects_unknown_or_malformed_identifiers(): void
    {
        $this->splitSale(3, 4);

        $this->get('/ticket/'.str_repeat('a', 48))->assertNotFound();
        $this->getJson('/api/tickets/'.str_repeat('a', 48))->assertNotFound();
        $this->get('/ticket/'.str_repeat('a', 10))->assertNotFound();
        $this->getJson('/api/tickets/1')->assertNotFound();
        $this->getJson('/api/tickets/'.strtoupper(Dispatch::first()->public_id))->assertNotFound();
    }

    /**
     * Crea una venta confirmada con parte en tienda y parte en bodega, y devuelve ambos despachos.
     *
     * @return array{0: Dispatch, 1: Dispatch}
     */
    private function splitSale(int $inStore, int $inWarehouse): array
    {
        $sale = $this->draftSale($inStore + $inWarehouse);
        $line = SaleLine::where('sale_id', $sale)->sole();
        $this->asAdmin(fn () => app(SaleService::class)->confirm(
            $sale,
            [$line->id => [$this->store => $inStore, $this->warehouse => $inWarehouse]],
            [['method' => 'cash', 'applied' => (string) (($inStore + $inWarehouse) * 10).'.00']],
            'split.'.$sale,
        ));

        return [
            Dispatch::where(['sale_id' => $sale, 'location_id' => $this->store])->sole(),
            Dispatch::where(['sale_id' => $sale, 'location_id' => $this->warehouse])->sole(),
        ];
    }

    private function draftSale(int $quantity): int
    {
        return $this->asAdmin(fn () => app(SaleService::class)->draft($this->customer, [['product_id' => $this->product, 'quantity' => $quantity]]));
    }

    private function prepare(Dispatch $dispatch, User $operator): void
    {
        $this->actingAsSanctum($operator);
        $this->postJson("/api/despachos/$dispatch->id/preparar")->assertOk();
        $this->postJson("/api/despachos/$dispatch->id/listo")->assertOk();
    }

    private function lineOf(Dispatch $dispatch): int
    {
        return $dispatch->dispatchLines()->sole()->id;
    }

    private function physical(int $location): string
    {
        return app(Inventory::class)->balance($this->product, $location)->physical;
    }

    private function reserved(int $location): string
    {
        return app(Inventory::class)->balance($this->product, $location)->reserved;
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
