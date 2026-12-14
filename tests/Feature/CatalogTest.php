<?php

namespace Tests\Feature;

use App\FerreStock\Actor;
use App\FerreStock\Catalog;
use App\FerreStock\Inventory;
use App\FerreStock\SaleService;
use App\FerreStock\TransferService;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Product;
use App\Models\SaleLine;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_web_catalogs_render_forms_lists_and_soft_delete_workflow(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'root', 'active' => true]));

        $this->get('/catalogos/desconocido')->assertNotFound();

        foreach (['unidades' => ['fractional' => '1'], 'categorias' => [], 'marcas' => [], 'ubicaciones' => ['kind' => 'store']] as $catalog => $fields) {
            $this->get(route('catalogs.create', $catalog))->assertOk()->assertSee('Código permanente');
            $created = $this->post(route('catalogs.store', $catalog), $fields + ['code' => 'DEMO', 'name' => 'Prueba de catálogo', 'active' => '1']);
            $created->assertRedirect()->assertSessionHasNoErrors();
            $edit = $created->headers->get('Location');
            $this->get($edit)->assertOk()->assertSee('Prueba de catálogo');
            $this->get(route('catalogs.index', ['catalog' => $catalog, 'q' => 'DEMO', 'active' => '1']))
                ->assertOk()->assertSee('Prueba de catálogo');
            $endpoint = str_replace('/editar', '', $edit);
            $this->delete($endpoint)->assertRedirect(route('catalogs.index', $catalog));
            $this->get(route('catalogs.index', $catalog))->assertDontSee('Prueba de catálogo');
            $this->get(route('catalogs.trash', $catalog))->assertOk()->assertSee('Prueba de catálogo');
            $this->post($endpoint.'/restaurar')->assertRedirect(route('catalogs.trash', $catalog));
        }
    }

    public function test_web_location_form_manages_assignments(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'active' => true]));
        $worker = User::factory()->create(['role' => 'warehouse', 'active' => true]);
        $id = app(Catalog::class)->save(Location::class, ['code' => 'BOD', 'name' => 'Bodega', 'kind' => 'warehouse']);
        $params = ['ubicaciones', $id];
        $edit = route('catalogs.edit', $params);

        $this->get($edit)->assertOk()->assertSee($worker->name);
        $this->post(route('catalogs.assign', $params), ['user_id' => $worker->id])->assertRedirect($edit);
        $form = $this->get($edit)->assertOk()->assertSee($worker->email);
        $assignment = Location::findOrFail($id)->locationUsers()->sole();
        $revoke = route('catalogs.revoke', [...$params, $assignment->id]);
        $form->assertSee($revoke);
        $this->delete($revoke)->assertRedirect($edit);
        $this->get($edit)->assertDontSee($worker->email);
    }

    public function test_api_preserves_codes_in_trash_and_unit_divisibility(): void
    {
        $endpoint = '/api/catalogos/unidades';
        $fields = ['code' => 'M', 'name' => 'Metro', 'fractional' => true];
        $this->getJson($endpoint)->assertUnauthorized();
        $this->authenticate(User::factory()->create(['role' => 'root', 'active' => true]));

        $id = $this->postJson($endpoint, $fields)->assertCreated()->assertJsonPath('data.fractional', true)->json('data.id');
        $this->patchJson("$endpoint/$id", ['name' => 'Metro lineal'])->assertOk();
        $this->patchJson("$endpoint/$id", ['fractional' => false])->assertUnprocessable();
        $this->patchJson("$endpoint/$id", ['code' => 'ML'])->assertUnprocessable();
        $this->deleteJson("$endpoint/$id")->assertNoContent();
        $this->getJson("$endpoint/$id")->assertNotFound();
        $this->postJson($endpoint, $fields)->assertUnprocessable();
        $this->getJson("$endpoint/papelera")->assertOk()->assertJsonPath('data.0.id', $id);
        $this->postJson("$endpoint/$id/restaurar")->assertOk()->assertJsonPath('data.code', 'M');
    }

    #[TestWith(['admin', 404])]
    #[TestWith(['cashier', 403])]
    #[TestWith(['warehouse', 403])]
    public function test_only_root_can_see_or_restore_deleted_records(string $role, int $status): void
    {
        $this->actingAs(User::factory()->create(['role' => 'root', 'active' => true]));
        $id = app(Catalog::class)->save(Unit::class, ['code' => 'M', 'name' => 'Metro']);
        app(Catalog::class)->trash(Unit::class, $id);
        $this->actingAs(User::factory()->create(['role' => $role, 'active' => true]));

        $this->get(route('catalogs.trash', 'unidades'))->assertStatus($status);
        $this->post(route('catalogs.restore', ['unidades', $id]))->assertStatus($status);
        $this->assertSoftDeleted('units', ['id' => $id]);
    }

    public function test_admin_delete_looks_permanent(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'active' => true]));
        $id = app(Catalog::class)->save(Unit::class, ['code' => 'M', 'name' => 'Metro']);

        $this->get(route('catalogs.edit', ['unidades', $id]))->assertOk()->assertSee('Eliminar')->assertDontSee('apelera');
        $this->get(route('catalogs.index', 'unidades'))->assertSee('>Eliminar</button>', false)->assertDontSee('apelera');
        $this->delete(route('catalogs.destroy', ['unidades', $id]))->assertSessionHas('status', 'Registro eliminado.');

        $this->assertSoftDeleted('units', ['id' => $id]);
    }

    public function test_location_assignment_is_audited_and_limits_warehouse_access(): void
    {
        $endpoint = '/api/catalogos/ubicaciones';
        $admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $worker = User::factory()->create(['role' => 'warehouse', 'active' => true]);
        $this->authenticate($admin);
        $origin = $this->postJson($endpoint, ['code' => 'BOD', 'name' => 'Bodega', 'kind' => 'warehouse'])->assertCreated()->json('data.id');
        $destination = $this->postJson($endpoint, ['code' => 'TDA', 'name' => 'Tienda', 'kind' => 'store'])->assertCreated()->json('data.id');
        $this->postJson("$endpoint/$origin/personal", ['user_id' => $admin->id])->assertUnprocessable();
        $assignment = $this->postJson("$endpoint/$origin/personal", ['user_id' => $worker->id])->assertOk()->json('data.id');
        $this->deleteJson("$endpoint/$destination/personal/$assignment")->assertNotFound();

        $this->authenticate($worker);
        $this->getJson($endpoint)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $origin);
        $this->getJson("$endpoint/$origin")->assertOk();
        $this->getJson("$endpoint/$destination")->assertForbidden();
        $this->getJson("$endpoint/papelera")->assertNotFound();
        $this->patchJson("$endpoint/$origin", ['name' => 'Otro nombre'])->assertForbidden();

        $this->authenticate($admin);
        $this->deleteJson("$endpoint/$origin/personal/$assignment")->assertNoContent();
        $this->authenticate($worker);
        $this->getJson($endpoint)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("$endpoint/$origin")->assertForbidden();

        $this->authenticate($admin);
        $this->postJson("$endpoint/$origin/personal", ['user_id' => $worker->id])->assertOk()->assertJsonPath('data.id', $assignment);
        foreach (['created', 'deleted', 'restored'] as $action) {
            $this->assertDatabaseHas('audit_logs', [
                'entity' => 'location_users', 'entity_id' => $assignment, 'action' => $action,
                'actor_id' => $admin->id, 'source' => 'api',
            ]);
        }
    }

    public function test_location_cannot_be_disabled_or_deleted_with_a_transfer_or_sale_reservation(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        [$origin, $destination] = app(Actor::class)->as($admin, 'system', function (): array {
            $catalog = app(Catalog::class);
            $origin = $catalog->save(Location::class, ['code' => 'BOD', 'name' => 'Bodega', 'kind' => 'warehouse']);
            $destination = $catalog->save(Location::class, ['code' => 'TDA', 'name' => 'Tienda', 'kind' => 'store']);
            $unit = $catalog->save(Unit::class, ['code' => 'U', 'name' => 'Unidad']);
            $product = $catalog->save(Product::class, ['sku' => 'P', 'name' => 'Producto', 'price' => 10, 'unit_id' => $unit]);
            $customer = $catalog->save(Customer::class, ['code' => 'C', 'name' => 'Mostrador', 'kind' => 'counter']);

            app(Inventory::class)->adjust($product, $origin, 'initial', 10, 'Existencia inicial', 'initial');
            $sales = app(SaleService::class);
            $sale = $sales->draft($customer, [['product_id' => $product, 'quantity' => 1]]);
            $line = SaleLine::where('sale_id', $sale)->sole();
            $sales->confirm($sale, [$line->id => [$origin => 1]], [['method' => 'cash', 'applied' => '10']], 'confirm');
            $transfers = app(TransferService::class);
            $transfer = $transfers->request($origin, $destination, [$product => 1], 'request');
            $transfers->prepare($transfer, 'prepare');
            $transfers->ship($transfer, 'ship');

            return [$origin, $destination];
        });

        $this->authenticate($admin);
        foreach ([$origin => 'reservas vigentes', $destination => 'traslados en curso'] as $id => $reason) {
            $endpoint = "/api/catalogos/ubicaciones/$id";
            $this->patchJson($endpoint, ['active' => false])->assertUnprocessable()->assertJsonValidationErrors('catalog')->assertSee($reason);
            $this->deleteJson($endpoint)->assertUnprocessable()->assertJsonValidationErrors('catalog')->assertSee($reason);
            $this->getJson($endpoint)->assertOk()->assertJsonPath('data.active', true);
        }
    }

    private function authenticate(User $user): void
    {
        $this->app['auth']->forgetGuards();
        $this->withToken($user->createToken('Pruebas')->plainTextToken);
    }
}
