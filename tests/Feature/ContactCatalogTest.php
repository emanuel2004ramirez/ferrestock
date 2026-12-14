<?php

namespace Tests\Feature;

use App\FerreStock\Catalog;
use App\FerreStock\Inventory;
use App\FerreStock\PurchaseService;
use App\FerreStock\Queries;
use App\FerreStock\QuoteService;
use App\FerreStock\SaleService;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Product;
use App\Models\Provider;
use App\Models\Purchase;
use App\Models\PurchaseLine;
use App\Models\Quote;
use App\Models\Receipt;
use App\Models\SaleLine;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContactCatalogTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'root', 'active' => true]);
        $this->actingAs($this->admin, 'web');
        $this->withToken($this->admin->createToken('Pruebas')->plainTextToken);
    }

    public function test_web_contact_options_and_api_permanent_codes(): void
    {
        $this->get('/catalogos/clientes/crear')->assertOk()->assertSee('Mostrador')->assertSee('Persona')->assertSee('Empresa');
        $this->post('/catalogos/clientes', ['code' => 'MOST', 'name' => 'Venta de mostrador', 'kind' => 'counter'])
            ->assertRedirect()->assertSessionHasNoErrors();

        foreach (['person', 'business'] as $kind) {
            $this->postJson('/api/catalogos/clientes', [
                'code' => strtoupper($kind), 'name' => 'Cliente '.$kind, 'kind' => $kind,
                'tax_id' => '08010000001234', 'email' => "$kind@example.com",
            ])->assertCreated()->assertJsonPath('data.kind', $kind);
        }
        $this->get('/catalogos/clientes?kind=business')->assertOk()->assertSee('Cliente business')->assertDontSee('Cliente person');
        $this->get('/catalogos/proveedores/crear')->assertOk()->assertSee('Correo electrónico');

        foreach (['clientes' => ['kind' => 'business'], 'proveedores' => []] as $slug => $extra) {
            $url = "/api/catalogos/$slug";
            $fields = $extra + ['code' => 'DEMO', 'name' => 'Contacto', 'tax_id' => '000123', 'email' => 'venta@example.com'];
            $id = $this->postJson($url, $fields)->assertCreated()->assertJsonPath('data.tax_id', '000123')->json('data.id');
            $this->patchJson("$url/$id", ['email' => 'inválido'])->assertUnprocessable();
            $this->patchJson("$url/$id", ['code' => 'OTRO'])->assertUnprocessable();
            $this->getJson("$url?q=venta@example.com")->assertOk()->assertJsonPath('data.0.id', $id);
            $this->deleteJson("$url/$id")->assertNoContent();
            $this->getJson("$url/$id")->assertNotFound();
            $this->postJson($url, $fields)->assertUnprocessable();
            $this->postJson("$url/$id/restaurar")->assertOk()->assertJsonPath('data.code', 'DEMO');
        }
    }

    public function test_product_provider_pair_is_unique_and_audited_through_restore(): void
    {
        $catalog = app(Catalog::class);
        $product = $this->makeProduct();
        $provider = $catalog->save(Provider::class, ['code' => 'FER', 'name' => 'Proveedor ferretero']);
        $otherProvider = $catalog->save(Provider::class, ['code' => 'ALT', 'name' => 'Proveedor alterno']);
        $fields = ['product_id' => $product, 'provider_id' => $provider];
        $url = '/api/catalogos/producto-proveedor';
        $this->get("/catalogos/producto-proveedor/crear?provider_id=$provider")->assertOk()->assertSee('Código del proveedor');
        $id = $this->postJson($url, $fields)->assertCreated()->assertJsonPath('data.supplier_sku', null)->json('data.id');
        $this->get('/catalogos/producto-proveedor?q=Proveedor+ferretero')->assertOk()->assertSee('Proveedor ferretero');
        $this->patchJson("$url/$id", ['supplier_sku' => 'FER-321'])->assertOk()->assertJsonPath('data.supplier_sku', 'FER-321');
        $this->patchJson("$url/$id", ['provider_id' => $otherProvider])->assertUnprocessable();
        $this->postJson($url, $fields)->assertUnprocessable();
        $this->deleteJson("$url/$id")->assertNoContent();
        $this->postJson($url, $fields)->assertUnprocessable();
        $this->getJson("$url/papelera")->assertOk()->assertJsonPath('data.0.id', $id);
        $this->postJson("$url/$id/restaurar")->assertOk()->assertJsonPath('data.supplier_sku', 'FER-321');
        $this->postJson($url, ['product_id' => $product, 'provider_id' => $otherProvider])->assertCreated();

        foreach (['created', 'updated', 'deleted', 'restored'] as $action) {
            $this->assertDatabaseHas('audit_logs', [
                'entity' => 'product_providers', 'entity_id' => $id,
                'action' => $action, 'actor_id' => $this->admin->id, 'source' => 'api',
            ]);
        }
    }

    public function test_historical_documents_load_soft_deleted_contacts(): void
    {
        $catalog = app(Catalog::class);
        $product = $this->makeProduct();
        $customer = $catalog->save(Customer::class, ['code' => 'CLI', 'name' => 'Cliente histórico', 'kind' => 'person']);
        $provider = $catalog->save(Provider::class, ['code' => 'PRO', 'name' => 'Proveedor histórico']);
        $location = $catalog->save(Location::class, ['code' => 'TDA', 'name' => 'Tienda', 'kind' => 'store']);
        $items = ['product_id' => $product, 'quantity' => 2];
        app(Inventory::class)->adjust($product, $location, 'initial', 5, 'Existencia inicial', 'initial');
        $sales = app(SaleService::class);
        $sale = $sales->draft($customer, [$items]);
        $quote = app(QuoteService::class)->draft($customer, now()->addDay()->toDateString(), [$items]);
        $purchases = app(PurchaseService::class);
        $purchase = $purchases->draft($provider, [$items + ['unit_cost' => '1.00']]);
        $purchases->approve($purchase);
        $line = PurchaseLine::where('purchase_id', $purchase)->sole();
        $receipt = $purchases->receive($purchase, $location, [$line->id => 2], 'recepcion');
        $saleLine = SaleLine::where('sale_id', $sale)->sole();
        $sales->confirm($sale, [$saleLine->id => [$location => 2]], [['method' => 'cash', 'applied' => '4.00']], 'venta');

        $this->deleteJson("/api/catalogos/clientes/$customer")->assertNoContent();
        $this->deleteJson("/api/catalogos/proveedores/$provider")->assertNoContent();
        $this->getJson('/api/catalogos/clientes')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/catalogos/proveedores')->assertOk()->assertJsonCount(0, 'data');

        $saleCustomer = app(Queries::class)->sales($sale)->items()[0]->customer;
        $quoteCustomer = Quote::with('customer')->findOrFail($quote)->customer;
        $purchaseProvider = Purchase::with('provider')->findOrFail($purchase)->provider;
        $receiptProvider = Receipt::with('provider')->findOrFail($receipt)->provider;
        $this->assertSame('Cliente histórico', $saleCustomer->name);
        $this->assertSame('Cliente histórico', $quoteCustomer->name);
        $this->assertSame('Proveedor histórico', $purchaseProvider->name);
        $this->assertSame('Proveedor histórico', $receiptProvider->name);
        foreach ([$saleCustomer, $quoteCustomer, $purchaseProvider, $receiptProvider] as $contact) {
            $this->assertTrue($contact->trashed());
        }
    }

    public function test_cashier_can_read_customers_and_provider_catalogs_require_admin(): void
    {
        $customer = app(Catalog::class)->save(Customer::class, ['code' => 'CLI', 'name' => 'Cliente', 'kind' => 'person']);
        $provider = app(Catalog::class)->save(Provider::class, ['code' => 'PRO', 'name' => 'Proveedor']);
        $cashier = User::factory()->create(['role' => 'cashier', 'active' => true]);
        $this->app['auth']->forgetGuards();
        $this->withToken($cashier->createToken('Caja')->plainTextToken);

        $this->getJson("/api/catalogos/clientes/$customer")->assertOk();
        $this->getJson('/api/catalogos/proveedores')->assertForbidden();
        $this->getJson("/api/catalogos/proveedores/$provider")->assertForbidden();
        $this->getJson('/api/catalogos/producto-proveedor')->assertForbidden();
        $this->deleteJson("/api/catalogos/clientes/$customer")->assertForbidden();
    }

    private function makeProduct(): int
    {
        $catalog = app(Catalog::class);
        $unit = $catalog->save(Unit::class, ['code' => 'UN', 'name' => 'Unidad']);

        return $catalog->save(Product::class, ['sku' => 'SKU1', 'name' => 'Producto', 'unit_id' => $unit, 'price' => '2.00']);
    }
}
