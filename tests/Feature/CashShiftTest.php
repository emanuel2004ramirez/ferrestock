<?php

namespace Tests\Feature;

use App\FerreStock\Catalog;
use App\FerreStock\Inventory;
use App\Models\CashShift;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Refund;
use App\Models\Sale;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CashShiftTest extends TestCase
{
    use RefreshDatabase;

    public function test_cashier_opens_charges_and_closes_with_an_audited_difference(): void
    {
        $admin = User::factory()->create(['active' => true, 'role' => 'admin']);
        $cashier = User::factory()->create(['active' => true, 'role' => 'cashier']);
        $other = User::factory()->create(['active' => true, 'role' => 'cashier']);
        $this->actingAs($admin);
        $catalog = app(Catalog::class);
        $store = $catalog->save(Location::class, ['code' => 'T1', 'name' => 'Tienda', 'kind' => 'store']);
        $customer = $catalog->save(Customer::class, ['code' => 'MOST', 'name' => 'Mostrador', 'kind' => 'counter']);
        $unit = $catalog->save(Unit::class, ['code' => 'U', 'name' => 'Unidad', 'fractional' => false]);
        $product = $catalog->save(Product::class, ['sku' => 'A1', 'name' => 'Martillo', 'unit_id' => $unit, 'price' => '20']);
        app(Inventory::class)->adjust($product, $store, 'initial', 2, 'Inicio', 'initial');

        $this->actingAs($cashier)->get('/pos/caja')->assertOk()->assertSee('Abrir turno');
        $this->post('/pos', ['customer_id' => $customer, 'items' => [['product_id' => $product, 'quantity' => 1]]])->assertRedirect();
        $sale = Sale::sole();
        $charge = ['allocations' => [$sale->saleLines()->sole()->id => [$store => 1]], 'cash' => '50', 'card' => '5', 'request_key' => 'sale'];
        $url = "/pos/$sale->id/confirmar";
        $this->post($url, $charge)->assertSessionHasErrors('pos');
        $this->assertDatabaseCount('payments', 0);

        $opening = ['location_id' => $store, 'register' => '1', 'opening_cash' => '500', 'request_key' => 'open'];
        $this->post('/pos/caja/abrir', $opening)->assertRedirect('/pos/caja')->assertSessionHasNoErrors();
        $shift = CashShift::sole();
        $this->actingAs($other)->post('/pos/caja/abrir', $opening)->assertSessionHasErrors('pos');
        $closing = ['counted_cash' => '510', 'request_key' => 'close'];
        $this->post("/pos/caja/$shift->id/cerrar", $closing)->assertForbidden();
        $this->actingAs($cashier)->post($url, $charge)->assertSessionHasNoErrors();
        $this->get('/pos/caja')->assertOk()->assertSee('L 515.00');
        $this->assertSame($shift->id, Payment::where('method', 'cash')->sole()->cash_shift_id);
        $this->post("/pos/caja/$shift->id/cerrar", $closing)->assertRedirect('/pos/caja')->assertSessionHasNoErrors();
        $shift->refresh();
        $this->assertSame(['515.00', '510.00', '-5.00'], [$shift->expected_cash, $shift->counted_cash, $shift->difference]);
        $this->post($url, $charge)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('payments', 2);
        $this->get('/pos/caja')->assertOk()->assertSee('Faltante');

        $this->actingAs($admin)->post('/pos/caja/abrir', ['request_key' => 'admin-open'] + $opening)->assertSessionHasNoErrors();
        $refundShift = CashShift::latest('id')->firstOrFail();
        $this->post("/ventas/$sale->id/anular", ['reason' => 'Cliente desistió', 'request_key' => 'void'])->assertSessionHasNoErrors();
        $this->get('/pos/caja')->assertOk()->assertSee('L 485.00');
        $this->post("/pos/caja/$refundShift->id/cerrar", ['counted_cash' => '485', 'request_key' => 'admin-close'])->assertSessionHasNoErrors();
        $this->assertSame('0.00', $refundShift->fresh()->difference);
        $this->assertSame('515.00', $shift->fresh()->expected_cash);
    }

    public function test_an_admin_without_a_shift_refunds_from_the_drawer_that_collected_the_sale(): void
    {
        $admin = User::factory()->create(['active' => true, 'role' => 'admin']);
        $cashier = User::factory()->create(['active' => true, 'role' => 'cashier']);
        $this->actingAs($admin);
        $catalog = app(Catalog::class);
        $store = $catalog->save(Location::class, ['code' => 'T1', 'name' => 'Tienda', 'kind' => 'store']);
        $customer = $catalog->save(Customer::class, ['code' => 'MOST', 'name' => 'Mostrador', 'kind' => 'counter']);
        $unit = $catalog->save(Unit::class, ['code' => 'U', 'name' => 'Unidad', 'fractional' => false]);
        $product = $catalog->save(Product::class, ['sku' => 'A1', 'name' => 'Martillo', 'unit_id' => $unit, 'price' => '20']);
        app(Inventory::class)->adjust($product, $store, 'initial', 2, 'Inicio', 'initial');

        $this->actingAs($cashier)->post('/pos/caja/abrir', ['location_id' => $store, 'register' => '1', 'opening_cash' => '500', 'request_key' => 'open']);
        $this->post('/pos', ['customer_id' => $customer, 'items' => [['product_id' => $product, 'quantity' => 1]]]);
        $sale = Sale::sole();
        $this->post("/pos/$sale->id/confirmar", ['allocations' => [$sale->saleLines()->sole()->id => [$store => 1]], 'cash' => '20', 'request_key' => 'sale'])
            ->assertSessionHasNoErrors();

        $this->actingAs($admin)->post("/ventas/$sale->id/anular", ['reason' => 'Cliente desistió', 'request_key' => 'void'])->assertSessionHasNoErrors();

        $this->assertSame(CashShift::sole()->id, (int) Refund::sole()->cash_shift_id);
        $this->actingAs($cashier)->get('/pos/caja')->assertOk()->assertSee('L 500.00');
    }
}
