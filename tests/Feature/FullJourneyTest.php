<?php

namespace Tests\Feature;

use App\FerreStock\Actor;
use App\FerreStock\Inventory;
use App\FerreStock\QuoteService;
use App\Models\Delivery;
use App\Models\Dispatch;
use App\Models\DispatchLine;
use App\Models\Movement;
use App\Models\Payment;
use App\Models\Quote;
use App\Models\QuoteLine;
use App\Models\Receipt;
use App\Models\Refund;
use App\Models\Reservation;
use App\Models\Sale;
use App\Models\SalesReturn;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Recorrido completo de negocio sobre SQLite en memoria: catálogos, compra y recepción, cotización,
 * venta, pago, reservas, despacho, entrega, devolución y reembolso, con reintentos idempotentes.
 */
class FullJourneyTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $cashier;

    private User $warehouseWorker;

    private int $store;

    private int $warehouse;

    private int $product;

    private int $customer;

    private int $provider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $this->cashier = User::factory()->create(['role' => 'cashier', 'active' => true]);
        $this->warehouseWorker = User::factory()->create(['role' => 'warehouse', 'active' => true]);
    }

    public function test_complete_business_journey_from_purchase_to_refund(): void
    {
        $this->createCatalogsThroughTheApi();

        $this->receivePurchaseAndRetry();
        $this->assertStock($this->warehouse, '30.0000', '0.0000', '0.0000');
        $this->assertStock($this->store, '20.0000', '0.0000', '0.0000');

        [$quote, $quoteLine] = $this->createAndAcceptQuote();

        $sale = $this->convertQuoteIntoPaidSale($quote, $quoteLine);
        $this->assertStock($this->store, '20.0000', '3.0000', '0.0000');
        $this->assertStock($this->warehouse, '30.0000', '2.0000', '0.0000');

        [$storeDelivery, $warehouseDeliveries] = $this->dispatchAndDeliver($sale);
        $this->assertStock($this->store, '17.0000', '0.0000', '0.0000');
        $this->assertStock($this->warehouse, '28.0000', '0.0000', '0.0000');
        $this->assertSame(['delivered', 'delivered'], Dispatch::where('sale_id', $sale)->orderBy('id')->pluck('status')->all());
        $this->assertCount(2, $warehouseDeliveries);

        $this->returnAndRefund($sale, $storeDelivery);
        $this->assertStock($this->store, '19.0000', '0.0000', '1.0000');

        Sanctum::actingAs($this->admin);
        $this->getJson('/api/reportes/ventas?from='.now('America/Tegucigalpa')->toDateString().'&to='.now('America/Tegucigalpa')->toDateString())
            ->assertOk();
        $this->assertSame('50.00', number_format((float) Payment::where('sale_id', $sale)->sum('applied'), 2, '.', ''));
        $this->assertSame('20.00', number_format((float) Refund::sum('amount'), 2, '.', ''));
    }

    public function test_journey_endpoints_reject_missing_tokens_and_unauthorised_roles(): void
    {
        $this->getJson('/api/compras')->assertUnauthorized();
        $this->postJson('/api/pos', [])->assertUnauthorized();
        $this->getJson('/api/despachos')->assertUnauthorized();
        $this->postJson('/api/ventas/1/devoluciones', [])->assertUnauthorized();

        Sanctum::actingAs($this->cashier);
        $this->getJson('/api/compras')->assertForbidden();
        $this->postJson('/api/ventas/1/devoluciones', [])->assertForbidden();
        $this->postJson('/api/catalogos/unidades', ['code' => 'UN', 'name' => 'Unidad', 'fractional' => false])->assertForbidden();

        Sanctum::actingAs($this->warehouseWorker);
        $this->postJson('/api/pos', [])->assertForbidden();
        $this->getJson('/api/reportes/ventas')->assertForbidden();
    }

    private function createCatalogsThroughTheApi(): void
    {
        Sanctum::actingAs($this->admin);
        $unit = $this->postJson('/api/catalogos/unidades', ['code' => 'UN', 'name' => 'Unidad', 'fractional' => false])->assertCreated()->json('data.id');
        $this->product = $this->postJson('/api/catalogos/productos', ['sku' => 'CLAVO', 'name' => 'Clavo de 2 pulgadas', 'price' => '10', 'unit_id' => $unit])->assertCreated()->json('data.id');
        $this->store = $this->postJson('/api/catalogos/ubicaciones', ['code' => 'TDA', 'name' => 'Tienda', 'kind' => 'store'])->assertCreated()->json('data.id');
        $this->warehouse = $this->postJson('/api/catalogos/ubicaciones', ['code' => 'BOD', 'name' => 'Bodega', 'kind' => 'warehouse'])->assertCreated()->json('data.id');
        $this->customer = $this->postJson('/api/catalogos/clientes', ['code' => 'MOST', 'name' => 'Mostrador', 'kind' => 'counter'])->assertCreated()->json('data.id');
        $this->provider = $this->postJson('/api/catalogos/proveedores', ['code' => 'PROV', 'name' => 'Proveedor de prueba'])->assertCreated()->json('data.id');
        $this->postJson("/api/catalogos/ubicaciones/{$this->warehouse}/personal", ['user_id' => $this->warehouseWorker->id])->assertOk();
        $this->postJson('/api/catalogos/unidades', ['code' => 'UN', 'name' => 'Duplicada', 'fractional' => false])->assertUnprocessable();
    }

    private function receivePurchaseAndRetry(): void
    {
        Sanctum::actingAs($this->admin);
        $draft = ['provider_id' => $this->provider, 'items' => [['product_id' => $this->product, 'quantity' => '50', 'unit_cost' => '6.00']]];
        $purchase = $this->postJson('/api/compras', $draft)->assertCreated()->json('purchase_id');
        $this->postJson("/api/compras/$purchase/aprobar")->assertOk()->assertJsonPath('status', 'approved');
        $line = $this->getJson("/api/compras/$purchase")->assertOk()->json('data.purchase_lines.0.id');

        Sanctum::actingAs($this->warehouseWorker);
        $inBodega = ['location_id' => $this->warehouse, 'quantities' => [$line => '30']];
        $first = $this->postJson("/api/compras/$purchase/recepciones", $inBodega, ['Idempotency-Key' => 'rec-bodega'])->assertOk()->json('receipt_id');
        $retry = $this->postJson("/api/compras/$purchase/recepciones", $inBodega, ['Idempotency-Key' => 'rec-bodega'])->assertOk()->json('receipt_id');
        $this->assertSame($first, $retry, 'El reintento con la misma clave debe devolver la misma recepción.');
        $this->assertSame(1, Receipt::count());
        $this->postJson("/api/compras/$purchase/recepciones", ['location_id' => $this->store, 'quantities' => [$line => '1']], ['Idempotency-Key' => 'rec-ajena'])->assertForbidden();

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/compras/$purchase/recepciones", ['location_id' => $this->store, 'quantities' => [$line => '99']], ['Idempotency-Key' => 'rec-exceso'])->assertUnprocessable();
        $this->postJson("/api/compras/$purchase/recepciones", ['location_id' => $this->store, 'quantities' => [$line => '20']], ['Idempotency-Key' => 'rec-tienda'])->assertOk();
        $this->assertSame(2, Receipt::count());
        $this->getJson("/api/compras/$purchase")->assertJsonPath('data.status', 'received');
    }

    /**
     * @return array{int, int}
     */
    private function createAndAcceptQuote(): array
    {
        $quotes = app(QuoteService::class);
        $quote = app(Actor::class)->as($this->admin, 'console', function () use ($quotes): int {
            $id = $quotes->draft($this->customer, now()->addDays(3)->toDateString(), [['product_id' => $this->product, 'quantity' => '5']]);
            $quotes->transition($id, 'accepted');

            return $id;
        });
        $this->assertSame('accepted', Quote::findOrFail($quote)->status);
        $this->assertSame('50.00', Quote::findOrFail($quote)->total);

        return [$quote, QuoteLine::where('quote_id', $quote)->sole()->id];
    }

    private function convertQuoteIntoPaidSale(int $quote, int $quoteLine): int
    {
        Sanctum::actingAs($this->cashier);
        $body = ['allocations' => [$quoteLine => [$this->store => '3', $this->warehouse => '2']], 'cash' => '60.00'];
        $this->postJson("/api/pos/cotizaciones/$quote/convertir", $body)->assertUnprocessable()->assertJsonValidationErrors('request_key');
        $this->assertSame(0, Sale::count(), 'Una solicitud inválida no debe crear la venta.');

        $headers = ['Idempotency-Key' => 'cotizacion-1'];
        $first = $this->postJson("/api/pos/cotizaciones/$quote/convertir", $body, $headers)->assertOk();
        $this->assertSame('50.00', $first->json('data.total'));
        $this->assertSame('10.00', $first->json('data.change'));
        $retry = $this->postJson("/api/pos/cotizaciones/$quote/convertir", $body, $headers)->assertOk();
        $this->assertSame($first->json('data.id'), $retry->json('data.id'));

        $sale = $first->json('data.id');
        $this->assertSame(1, Sale::count());
        $this->assertSame(1, Payment::count());
        $this->assertSame(2, Reservation::count());
        $this->assertSame('confirmed', Sale::findOrFail($sale)->status);
        $this->assertSame('converted', Quote::findOrFail($quote)->status);
        $this->assertSame('50.00', number_format((float) Payment::sole()->applied, 2, '.', ''));

        return $sale;
    }

    /**
     * @return array{int, list<int>}
     */
    private function dispatchAndDeliver(int $sale): array
    {
        $store = Dispatch::where(['sale_id' => $sale, 'location_id' => $this->store])->sole();
        $warehouse = Dispatch::where(['sale_id' => $sale, 'location_id' => $this->warehouse])->sole();
        $this->assertSame(['pending', 'pending'], [$store->status, $warehouse->status]);

        Sanctum::actingAs($this->cashier);
        $this->postJson("/api/despachos/$store->id/preparar")->assertOk();
        $this->postJson("/api/despachos/$store->id/listo")->assertOk();
        $storeLine = DispatchLine::where('dispatch_id', $store->id)->sole()->id;
        $delivery = ['quantities' => [$storeLine => '3']];
        $first = $this->postJson("/api/despachos/$store->id/entregas", $delivery, ['Idempotency-Key' => 'entrega-tienda'])->assertCreated()->assertJsonPath('status', 'delivered');
        $retry = $this->postJson("/api/despachos/$store->id/entregas", $delivery, ['Idempotency-Key' => 'entrega-tienda'])->assertCreated();
        $this->assertSame($first->json('delivery_id'), $retry->json('delivery_id'));
        $this->postJson("/api/despachos/$store->id/entregas", ['quantities' => [$storeLine => '1']], ['Idempotency-Key' => 'entrega-extra'])->assertUnprocessable();

        Sanctum::actingAs($this->warehouseWorker);
        $this->postJson("/api/despachos/$warehouse->id/preparar")->assertOk();
        $this->postJson("/api/despachos/$warehouse->id/listo")->assertOk();
        $warehouseLine = DispatchLine::where('dispatch_id', $warehouse->id)->sole()->id;
        $partial = $this->postJson("/api/despachos/$warehouse->id/entregas", ['quantities' => [$warehouseLine => '1']], ['Idempotency-Key' => 'entrega-bodega-1'])->assertCreated();
        $partial->assertJsonPath('status', 'partial');
        $final = $this->postJson("/api/despachos/$warehouse->id/entregas", ['quantities' => [$warehouseLine => '1']], ['Idempotency-Key' => 'entrega-bodega-2'])->assertCreated();
        $final->assertJsonPath('status', 'delivered');
        $this->assertSame(3, Delivery::count(), 'Debe haber una entrega de tienda y dos de bodega, sin duplicados por reintento.');

        return [$first->json('delivery_id'), [$partial->json('delivery_id'), $final->json('delivery_id')]];
    }

    private function returnAndRefund(int $sale, int $delivery): void
    {
        $line = Delivery::findOrFail($delivery)->deliveryLines()->sole()->id;
        $return = fn (string $condition): array => ['delivery_id' => $delivery, 'location_id' => $this->store, 'reason' => 'Producto devuelto por el cliente',
            'items' => [['delivery_line_id' => $line, 'quantity' => '1', 'condition' => $condition]]];

        Sanctum::actingAs($this->cashier);
        $this->postJson("/api/ventas/$sale/devoluciones", $return('fit'), ['Idempotency-Key' => 'dev-caja'])->assertForbidden();

        Sanctum::actingAs($this->admin);
        $payment = Payment::sole()->id;
        $fit = $this->postJson("/api/ventas/$sale/devoluciones", $return('fit'), ['Idempotency-Key' => 'dev-apta'])->assertCreated();
        $this->assertSame([['payment_id' => $payment, 'amount' => '10.00']], $fit->json('refunds'));
        $retry = $this->postJson("/api/ventas/$sale/devoluciones", $return('fit'), ['Idempotency-Key' => 'dev-apta'])->assertCreated();
        $this->assertSame($fit->json('return_id'), $retry->json('return_id'));
        $this->assertSame(1, SalesReturn::count());
        $this->assertSame(1, Refund::count());

        $damaged = $this->postJson("/api/ventas/$sale/devoluciones", $return('damaged'), ['Idempotency-Key' => 'dev-danada'])->assertCreated();
        $this->assertSame([['payment_id' => $payment, 'amount' => '10.00']], $damaged->json('refunds'));

        $excess = $return('fit');
        $excess['items'][0]['quantity'] = '2';
        $this->postJson("/api/ventas/$sale/devoluciones", $excess, ['Idempotency-Key' => 'dev-exceso'])->assertUnprocessable();
        $this->assertSame(2, SalesReturn::count());
        $this->assertSame(2, Refund::count());
    }

    private function assertStock(int $location, string $physical, string $reserved, string $damaged): void
    {
        $stock = app(Inventory::class)->balance($this->product, $location);
        $this->assertSame([$physical, $reserved, $damaged], [$stock->physical, $stock->reserved, $stock->damaged]);
        $movements = Movement::where(['location_id' => $location, 'product_id' => $this->product])->get();
        foreach (['physical', 'reserved', 'damaged'] as $field) {
            $sum = $movements->reduce(fn (string $carry, Movement $movement): string => bcadd($carry, $movement->{$field.'_delta'}, 4), '0.0000');
            $this->assertSame($stock->$field, $sum, "El saldo $field debe coincidir con la suma de movimientos.");
        }
    }
}
