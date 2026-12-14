<?php

namespace Tests\Feature;

use App\FerreStock\Actor;
use App\FerreStock\Catalog;
use App\FerreStock\Inventory;
use App\FerreStock\Operation;
use App\FerreStock\QuoteService;
use App\FerreStock\RuleViolation;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Product;
use App\Models\Quote;
use App\Models\QuoteRequest;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/** Catálogo público y solicitudes de cotización, desde el visitante hasta la caja. */
class StorefrontTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $cashier;

    private int $hammer;

    private int $paint;

    private int $cement;

    private int $hidden;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->user('admin');
        $this->cashier = $this->user('cashier');

        $this->asAdmin(function (): void {
            $catalog = app(Catalog::class);
            $unit = $catalog->save(Unit::class, ['code' => 'UN', 'name' => 'Unidad', 'fractional' => false]);
            $store = $catalog->save(Location::class, ['code' => 'TDA', 'name' => 'Tienda Centro', 'kind' => 'store', 'address' => 'Barrio El Centro']);
            foreach (['hammer' => 'Martillo', 'paint' => 'Pintura', 'cement' => 'Cemento'] as $property => $name) {
                $this->{$property} = $catalog->save(Product::class, ['sku' => strtoupper($property), 'name' => $name, 'price' => '12.50', 'unit_id' => $unit]);
            }
            $this->hidden = $catalog->save(Product::class, ['sku' => 'OLD', 'name' => 'Descontinuado', 'price' => '1', 'unit_id' => $unit, 'active' => false]);
            app(Inventory::class)->adjust($this->hammer, $store, 'initial', 731, 'Inicial', 'hammer');
            app(Inventory::class)->adjust($this->paint, $store, 'initial', 2, 'Inicial', 'paint');
            app(Inventory::class)->minimum($this->paint, $store, 5);
        });
    }

    public function test_visitor_sees_prices_and_stock_levels_without_quantities(): void
    {
        config(['store.whatsapp' => '']);

        $this->get('/catalogo')->assertOk()
            ->assertSee(['Martillo', 'L 12.50', 'Disponible', 'Pocas unidades', 'Agotado', 'Barrio El Centro'])
            ->assertDontSee(['Descontinuado', '731', 'wa.me']);

        $this->getJson('/api/tienda/productos?q=Mart')->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.availability', 'available')
            ->assertJsonMissingPath('data.0.stocks');
    }

    public function test_search_refreshes_only_the_product_list_and_shows_whatsapp_when_configured(): void
    {
        config(['store.whatsapp' => '50400000000']);

        $this->get('/catalogo')->assertSee('https://wa.me/50400000000', false);
        $this->get('/catalogo?q=CEMENT', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
            ->assertViewIs('store.products')->assertSee('Cemento')->assertDontSee('Martillo');
    }

    public function test_visitor_builds_a_list_and_sends_it_once(): void
    {
        $this->post('/catalogo/lista', ['product_id' => $this->hammer, 'quantity' => '2'])->assertSessionHasNoErrors();
        $this->post('/catalogo/lista', ['product_id' => $this->hammer, 'quantity' => '1']);
        $this->post('/catalogo/lista', ['product_id' => $this->paint, 'quantity' => '4']);
        $this->patch('/catalogo/lista', ['quantities' => [$this->paint => '6']]);
        $this->get('/catalogo/lista')->assertOk()->assertSee(['Martillo', 'Total estimado L 112.50']);
        $this->delete("/catalogo/lista/$this->paint");

        $contact = ['name' => 'Ana López', 'phone' => '9999-9999', 'note' => 'Para el sábado'];
        $this->post('/catalogo/solicitud', $contact)->assertRedirect('/catalogo/enviada')->assertSessionMissing('quote_list');

        $request = QuoteRequest::sole();
        $this->assertSame(['pending', '37.50', 'Para el sábado'], [$request->status, $request->total, $request->note]);
        $this->assertSame('3.0000', $request->items[0]['quantity']);
        $this->assertSame(0, Quote::count());
        $this->post('/catalogo/solicitud', $contact)->assertSessionHasErrors('store');
        $this->assertSame(1, QuoteRequest::count());
    }

    public function test_list_drops_a_product_that_left_the_catalog(): void
    {
        $this->withSession(['quote_list' => [$this->hidden => '1.0000']])->get('/catalogo/lista')->assertOk()
            ->assertSee('ya no están disponibles')->assertSessionHas('quote_list', []);
    }

    #[TestWith(['hidden', '1'])]
    #[TestWith(['hammer', '0'])]
    #[TestWith(['hammer', '1.5'])]
    public function test_invalid_item_is_rejected(string $product, string $quantity): void
    {
        $this->postJson('/api/tienda/solicitudes', ['name' => 'Ana', 'phone' => '99999999', 'items' => [['product_id' => $this->{$product}, 'quantity' => $quantity]]])
            ->assertUnprocessable();

        $this->assertSame(0, QuoteRequest::count());
    }

    public function test_contact_data_is_required(): void
    {
        $this->post('/catalogo/solicitud', ['phone' => 'llámeme'])->assertSessionHasErrors(['name', 'phone']);
    }

    public function test_public_api_stores_the_request_with_current_prices(): void
    {
        $this->postJson('/api/tienda/solicitudes', [
            'name' => 'Ana', 'phone' => '99999999', 'total' => '0.01', 'items' => [['product_id' => $this->cement, 'quantity' => '2']],
        ])->assertCreated()->assertJsonPath('data.total', '25.00');
    }

    public function test_submissions_are_rate_limited(): void
    {
        $body = ['name' => 'Ana', 'phone' => '99999999', 'items' => [['product_id' => $this->cement, 'quantity' => '1']]];
        foreach (range(1, 5) as $attempt) {
            $this->postJson('/api/tienda/solicitudes', $body)->assertCreated();
        }

        $this->postJson('/api/tienda/solicitudes', $body)->assertTooManyRequests();
    }

    public function test_cashier_turns_a_request_into_a_draft_quote_only_once(): void
    {
        $request = $this->pendingRequest();
        $this->actingAs($this->cashier)->get('/solicitudes')->assertOk()->assertSee(['Ana López', 'Pendiente']);
        $this->get("/solicitudes/$request->id")->assertOk()->assertSee('Registrar como cliente nuevo');

        $form = ['customer_id' => '', 'valid_until' => today()->addWeek()->toDateString()];
        $this->post("/solicitudes/$request->id/cotizar", $form)->assertSessionHasNoErrors()->assertRedirect("/solicitudes/$request->id");

        $quote = Quote::sole();
        $this->assertSame(['draft', '25.00'], [$quote->status, $quote->total]);
        $this->assertSame(['WEB-'.$request->id, 'Ana López'], [$quote->customer->code, $quote->customer->name]);
        $request->refresh();
        $this->assertSame(['quoted', $quote->id, $this->cashier->id], [$request->status, $request->quote_id, $request->handled_by]);
        $this->assertDatabaseHas('audit_logs', ['entity' => 'quote_requests', 'action' => 'quoted', 'actor_id' => $this->cashier->id]);
        $this->get('/pos')->assertSee('Cotizaciones por aprobar');
        $this->post("/solicitudes/$request->id/cotizar", $form)->assertSessionHasErrors('request');
        $this->assertSame(1, Quote::count());
    }

    public function test_failed_quote_keeps_the_request_pending_and_creates_no_customer(): void
    {
        $request = $this->pendingRequest();

        $this->actingAs($this->cashier)->post("/solicitudes/$request->id/cotizar", ['valid_until' => today()->subDay()->toDateString()])
            ->assertSessionHasErrors('request');

        $this->assertSame('pending', $request->refresh()->status);
        $this->assertSame(0, Customer::count());
    }

    public function test_staff_api_lists_and_dismisses_requests(): void
    {
        $request = $this->pendingRequest();
        Sanctum::actingAs($this->cashier);

        $this->getJson('/api/solicitudes?status=pending&q=Ana')->assertOk()->assertJsonPath('total', 1);
        $this->postJson("/api/solicitudes/$request->id/descartar")->assertOk();
        $this->getJson("/api/solicitudes/$request->id")->assertJsonPath('data.status', 'dismissed');
        $this->postJson("/api/solicitudes/$request->id/cotizar", ['valid_until' => today()->addDay()->toDateString()])->assertUnprocessable();
    }

    #[TestWith(['warehouse'])]
    #[TestWith(['display'])]
    public function test_other_roles_cannot_see_the_contact_data(string $role): void
    {
        $request = $this->pendingRequest();

        $this->actingAs($this->user($role))->get("/solicitudes/$request->id")->assertForbidden();
    }

    public function test_guest_cannot_see_the_requests(): void
    {
        $this->get('/solicitudes')->assertRedirect('/login');
        $this->getJson('/api/solicitudes')->assertUnauthorized();
    }

    public function test_quoted_request_offers_whatsapp_and_a_signed_printable_quote(): void
    {
        $request = $this->pendingRequest();
        $this->actingAs($this->cashier)->post("/solicitudes/$request->id/cotizar", ['valid_until' => today()->addWeek()->toDateString()]);
        $this->get("/solicitudes/$request->id")->assertOk()->assertSee('Enviar por WhatsApp');

        Sanctum::actingAs($this->cashier);
        $share = $this->getJson("/api/solicitudes/$request->id")->assertOk()->json('data.share');
        $phone = preg_replace('/\D+/', '', $request->phone);
        $this->assertStringStartsWith("https://wa.me/504$phone?text=", $share['whatsapp']);
        $this->assertStringContainsString($share['pdf'], rawurldecode($share['whatsapp']));

        $this->app['auth']->forgetGuards();
        $this->get($share['pdf'])->assertOk()->assertSee(['Ana López', 'Martillo', 'Total L 25.00', 'Imprimir / Guardar PDF']);
        $this->get('/cotizacion/'.Quote::sole()->id)->assertForbidden();

        $this->travel(2)->weeks();
        $this->get($share['pdf'])->assertOk()->assertSee('ya no está vigente');
        $this->actingAs($this->cashier)->get("/solicitudes/$request->id")->assertDontSee('Enviar por WhatsApp');
    }

    public function test_cashier_finds_the_quote_by_name_phone_or_number_and_sells_it(): void
    {
        $request = $this->pendingRequest();
        $this->actingAs($this->cashier)->post("/solicitudes/$request->id/cotizar", ['valid_until' => today()->addWeek()->toDateString()]);
        $quote = Quote::sole()->id;

        foreach (['ana', $request->phone, "#$quote"] as $search) {
            $this->get('/pos?buscar=1&cliente='.urlencode($search), ['X-Requested-With' => 'XMLHttpRequest'])
                ->assertOk()->assertViewIs('pos.found-quotes')->assertSee(['Ana López', 'Aceptar y vender']);
        }
        $this->get('/pos?buscar=1&cliente=nadie', ['X-Requested-With' => 'XMLHttpRequest'])->assertSee('No hay cotizaciones');

        $this->post("/pos/cotizaciones/$quote/estado", ['status' => 'accepted'])->assertRedirect("/pos?quote=$quote");
        $this->get('/pos?cliente=Ana')->assertOk()->assertSee('Vender');
        $this->get("/pos?quote=$quote")->assertOk()->assertSee('Entrega por producto');
    }

    public function test_cashier_can_cancel_a_quote_that_was_already_accepted(): void
    {
        $request = $this->pendingRequest();
        $this->actingAs($this->cashier)->post("/solicitudes/$request->id/cotizar", ['valid_until' => today()->addWeek()->toDateString()]);
        $quote = Quote::sole();

        $this->get('/pos?buscar=1&cliente=ana', ['X-Requested-With' => 'XMLHttpRequest'])->assertSee('Rechazar');
        $this->post("/pos/cotizaciones/$quote->id/estado", ['status' => 'accepted']);
        $this->get("/pos?quote=$quote->id")->assertOk()->assertSee('Anular cotización');
        $this->get('/pos?buscar=1&cliente=ana', ['X-Requested-With' => 'XMLHttpRequest'])->assertSee('value="cancelled"', false);
        $this->post("/pos/cotizaciones/$quote->id/estado", ['status' => 'cancelled'])->assertRedirect('/pos')->assertSessionHasNoErrors();

        $this->assertSame('cancelled', $quote->fresh()->status);
        $this->get('/pos?buscar=1&cliente=ana', ['X-Requested-With' => 'XMLHttpRequest'])->assertSee('No vigente')->assertDontSee('Aceptar y vender');
    }

    public function test_returning_customer_is_suggested_by_phone(): void
    {
        $first = $this->pendingRequest();
        $first->update(['phone' => '9999-1234']);
        $this->actingAs($this->cashier)->post("/solicitudes/$first->id/cotizar", ['valid_until' => today()->addWeek()->toDateString()]);
        $customer = Customer::sole();
        $again = $this->pendingRequest();
        $again->update(['name' => 'Anita', 'phone' => '+504 9999 1234']);

        $this->get("/solicitudes/$again->id")->assertOk()->assertSee('Parece que ya es cliente')->assertSee('mismo teléfono');

        Sanctum::actingAs($this->cashier);
        $this->getJson("/api/solicitudes/$again->id")->assertJsonPath('data.known_customer.id', $customer->id);
    }

    #[TestWith([1, true])]
    #[TestWith([2, false])]
    public function test_counter_customer_is_suggested_by_name_only_when_unambiguous(int $registered, bool $suggested): void
    {
        $this->asAdmin(function () use ($registered): void {
            foreach (range(1, $registered) as $number) {
                app(Catalog::class)->save(Customer::class, ['code' => "C$number", 'name' => 'ANA LóPEZ', 'kind' => 'person']);
            }
        });
        $request = $this->pendingRequest();
        $request->update(['name' => 'Ana López']);
        Sanctum::actingAs($this->cashier);

        $known = $this->getJson("/api/solicitudes/$request->id")->assertOk()->json('data.known_customer');

        $this->assertSame($suggested ? 'name' : null, $known['match'] ?? null);
    }

    public function test_a_request_without_stock_cannot_be_quoted_and_offers_to_tell_the_customer(): void
    {
        $request = $this->pendingRequest();
        $request->update(['items' => [
            ['product_id' => $this->paint, 'sku' => 'PAINT', 'name' => 'Pintura', 'unit' => 'Unidad', 'quantity' => '3.0000', 'unit_price' => '12.50', 'subtotal' => '37.50'],
            ['product_id' => $this->cement, 'sku' => 'CEMENT', 'name' => 'Cemento', 'unit' => 'Unidad', 'quantity' => '1.0000', 'unit_price' => '12.50', 'subtotal' => '12.50'],
        ]]);

        $this->actingAs($this->cashier)->get("/solicitudes/$request->id")->assertOk()
            ->assertSee(['Solo hay 2', 'Agotado', 'Avisar por WhatsApp'])->assertDontSee('Crear cotización</button>', false);
        $this->post("/solicitudes/$request->id/cotizar", ['valid_until' => today()->addWeek()->toDateString()])->assertSessionHasErrors('request');

        $this->assertSame([0, 0, 'pending'], [Quote::count(), Customer::count(), $request->refresh()->status]);
        Sanctum::actingAs($this->cashier);
        $this->getJson("/api/solicitudes/$request->id")->assertJsonPath("data.shortages.$this->paint.available", '2.0000');
    }

    public function test_lines_of_the_same_product_cannot_add_up_past_the_stock(): void
    {
        $customer = null;
        $this->asAdmin(function () use (&$customer): void {
            $customer = app(Catalog::class)->save(Customer::class, ['code' => 'C1', 'name' => 'Cliente', 'kind' => 'person']);
        });
        Sanctum::actingAs($this->cashier);
        $line = ['product_id' => $this->paint, 'quantity' => 2];

        $this->assertRuleRejects(fn () => app(QuoteService::class)->draft($customer, today()->addWeek()->toDateString(), [$line, $line]));
        $this->assertSame(0, Quote::count());
    }

    private function assertRuleRejects(callable $work): void
    {
        try {
            $work();
            $this->fail('Se esperaba que la cotización se rechazara.');
        } catch (RuleViolation $exception) {
            $this->assertStringContainsString('Pintura', $exception->getMessage());
        }
    }

    private function pendingRequest(): QuoteRequest
    {
        return QuoteRequest::factory()->create([
            'name' => 'Ana López', 'total' => '25.00',
            'items' => [['product_id' => $this->hammer, 'sku' => 'HAMMER', 'name' => 'Martillo', 'unit' => 'Unidad', 'quantity' => '2.0000', 'unit_price' => '12.50', 'subtotal' => '25.00']],
        ]);
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role, 'active' => true]);
    }

    private function asAdmin(callable $work): void
    {
        app(Actor::class)->as($this->admin, 'console', fn () => app(Operation::class)->run('test.setup', ['admin'], $work));
    }
}
