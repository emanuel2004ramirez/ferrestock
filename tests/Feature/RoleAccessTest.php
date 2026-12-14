<?php

namespace Tests\Feature;

use App\FerreStock\Actor;
use App\FerreStock\Catalog;
use App\Models\Customer;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/** Reglas de root, de la pantalla de entregas y del alta de clientes en caja. */
class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $root;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = $this->user('root');
        $this->admin = $this->user('admin');
    }

    #[TestWith(['/pos'])]
    #[TestWith(['/ventas'])]
    #[TestWith(['/despachos'])]
    #[TestWith(['/compras'])]
    #[TestWith(['/traslados'])]
    #[TestWith(['/inventario'])]
    #[TestWith(['/reportes/ventas'])]
    #[TestWith(['/usuarios'])]
    #[TestWith(['/catalogos/clientes'])]
    public function test_root_keeps_every_administrator_screen(string $path): void
    {
        $this->actingAs($this->root)->get($path)->assertOk();
    }

    public function test_an_administrator_cannot_grant_or_touch_root_accounts(): void
    {
        $this->actingAs($this->admin);
        $account = ['name' => 'Intruso', 'email' => 'intruso@example.test', 'password' => 'example-password-2026', 'role' => 'root'];

        $this->postJson('/api/usuarios', $account)->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->patchJson("/api/usuarios/{$this->admin->id}/acceso", ['role' => 'root', 'active' => true])->assertUnprocessable();
        $this->patchJson("/api/usuarios/{$this->root->id}/acceso", ['role' => 'cashier', 'active' => false])->assertForbidden();
        $this->get("/usuarios/{$this->root->id}/acceso")->assertOk()->assertSee('Solo una cuenta root')->assertDontSee('Guardar acceso');
        $this->get('/usuarios/crear')->assertOk()->assertDontSee('value="root"', false);

        $this->assertSame(['admin', 'root'], [$this->admin->fresh()->role, $this->root->fresh()->role]);
        $this->assertDatabaseMissing('users', ['email' => 'intruso@example.test']);
    }

    public function test_root_manages_root_accounts_but_one_active_root_must_remain(): void
    {
        $this->actingAs($this->root);

        $this->patchJson("/api/usuarios/{$this->root->id}/acceso", ['role' => 'admin', 'active' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('access');
        $this->patchJson("/api/usuarios/{$this->admin->id}/acceso", ['role' => 'root', 'active' => true])->assertOk();
        $this->patchJson("/api/usuarios/{$this->root->id}/acceso", ['role' => 'admin', 'active' => true])->assertOk();

        $this->assertSame(['root', 'admin'], [$this->admin->fresh()->role, $this->root->fresh()->role]);
    }

    public function test_console_promotes_an_existing_administrator_keeping_the_password(): void
    {
        $password = $this->admin->password;

        $this->artisan('ferrestock:asignar-root', ['email' => $this->admin->email])->assertSuccessful();
        $this->artisan('ferrestock:asignar-root', ['email' => $this->user('cashier')->email])->assertFailed();

        $this->assertSame(['root', $password], [$this->admin->fresh()->role, $this->admin->fresh()->password]);
        $this->assertDatabaseHas('audit_logs', ['entity' => 'users', 'entity_id' => $this->admin->id, 'action' => 'access_changed']);
    }

    public function test_display_account_sees_only_the_turns_of_its_assigned_location(): void
    {
        [$mine, $other] = $this->locations();
        $screen = $this->screen($mine);

        $this->actingAs($screen)->get('/inicio')->assertRedirect('/pantalla');
        $this->get('/pantalla')->assertRedirect("/pantalla/$mine");
        $this->get("/pantalla/$mine")->assertOk()->assertSee('Tienda Centro')->assertSee(route('display.show', $mine), false)->assertSee('pantalla.js', false);
        $this->get("/pantalla/$other")->assertForbidden();
        $this->get("/pantalla/$mine")->assertSee('data-exit-url="'.route('display.index', ['elegir' => 1]).'"', false)
            ->assertDontSee('Volver a ubicaciones')->assertDontSee('Cerrar sesión');
        $this->get('/pantalla?elegir=1')->assertOk()->assertSee('Cerrar sesión')->assertSee('Tienda Centro')->assertDontSee('Bodega Norte');
        $this->actingAs($this->admin)->get('/pantalla')->assertOk()->assertDontSee('Volver al inicio')->assertSee('data-exit-url', false)->assertSee('Bodega Norte');
        $this->actingAs($this->user('cashier'))->get("/pantalla/$mine")->assertForbidden();
    }

    #[TestWith(['GET', '/pos'])]
    #[TestWith(['GET', '/despachos'])]
    #[TestWith(['GET', '/despachos/validar'])]
    #[TestWith(['GET', '/inventario'])]
    #[TestWith(['GET', '/catalogos/productos'])]
    #[TestWith(['GET', '/asistente'])]
    #[TestWith(['POST', '/despachos/1/ticket'])]
    #[TestWith(['GET', '/api/despachos'])]
    #[TestWith(['GET', '/api/inventario'])]
    #[TestWith(['GET', '/api/usuarios'])]
    #[TestWith(['GET', '/api/ubicaciones/1/productos/1/posiciones'])]
    #[TestWith(['POST', '/api/despachos/1/qr'])]
    public function test_display_account_is_forbidden_everywhere_else(string $method, string $path): void
    {
        $screen = $this->screen($this->locations()[0]);
        str_starts_with($path, '/api/') ? Sanctum::actingAs($screen) : Auth::login($screen);

        $this->call($method, $path, server: ['HTTP_ACCEPT' => 'application/json'])->assertForbidden();
    }

    #[TestWith(['cashier', ['/pos', '/ventas', '/solicitudes', '/despachos', '/inventario', '/catalogos/clientes']])]
    #[TestWith(['warehouse', ['/compras', '/despachos', '/despachos/validar', '/traslados', '/inventario']])]
    public function test_staff_only_reaches_the_screens_of_their_job(string $role, array $allowed): void
    {
        $this->actingAs($this->user($role));
        $all = ['/pos', '/ventas', '/solicitudes', '/despachos', '/despachos/validar', '/compras', '/traslados', '/inventario',
            '/catalogos/clientes', '/catalogos/productos', '/catalogos/ubicaciones', '/asistente', '/reportes/ventas', '/reportes/existencias', '/usuarios'];
        $menu = $this->get('/inicio')->assertOk();

        foreach ($all as $path) {
            $link = 'href="'.url($path).'"';
            if (in_array($path, $allowed, true)) {
                $this->get($path)->assertOk();
            } else {
                $this->get($path)->assertForbidden();
                $menu->assertDontSee($link, false);
            }
        }
    }

    public function test_cashier_registers_customers_but_cannot_change_catalogs(): void
    {
        $this->actingAs($this->user('cashier'));
        $customer = ['code' => 'NUEVO', 'name' => 'Cliente nuevo', 'kind' => 'natural'];

        $this->get('/catalogos/clientes')->assertOk()->assertSee('Nuevo registro')->assertDontSee('Papelera');
        $this->get('/catalogos/clientes/crear')->assertOk();
        $this->post('/catalogos/clientes', ['kind' => array_key_first(Customer::KINDS)] + $customer)
            ->assertRedirect('/catalogos/clientes')->assertSessionHasNoErrors();
        $id = Customer::where('code', 'NUEVO')->sole()->id;
        $this->get('/pos')->assertOk()->assertSee('Identificar cliente')->assertSee('Consumidor final')
            ->assertSee('id="customer_id" value="'.$id.'"', false);
        $person = ['code' => 'CLI-123', 'name' => 'Ana López', 'kind' => 'person'];
        $this->postJson('/catalogos/clientes', $person)->assertCreated()->assertJsonPath('data.name', 'Ana López');
        $this->postJson('/catalogos/clientes', $person)->assertUnprocessable();
        $this->get('/pos')->assertSee('Ana López · CLI-123')->assertSee('id="customer_id" value="'.$id.'"', false);

        $this->patch("/catalogos/clientes/$id", ['name' => 'Cambiado'])->assertForbidden();
        $this->delete("/catalogos/clientes/$id")->assertForbidden();
        $this->post('/catalogos/productos', [])->assertForbidden();
        $this->get('/catalogos/ubicaciones/crear')->assertForbidden();
        $this->assertSame('Cliente nuevo', Customer::findOrFail($id)->name);
    }

    public function test_warehouse_staff_cannot_register_customers(): void
    {
        Sanctum::actingAs($this->user('warehouse'));

        $this->postJson('/api/catalogos/clientes', ['code' => 'X', 'name' => 'X', 'kind' => array_key_first(Customer::KINDS)])->assertForbidden();
    }

    /** @return array{0: int, 1: int} */
    private function locations(): array
    {
        return app(Actor::class)->as($this->admin, 'console', fn () => [
            app(Catalog::class)->save(Location::class, ['code' => 'TDA', 'name' => 'Tienda Centro', 'kind' => 'store']),
            app(Catalog::class)->save(Location::class, ['code' => 'BOD', 'name' => 'Bodega Norte', 'kind' => 'warehouse']),
        ]);
    }

    private function screen(int $location): User
    {
        $screen = $this->user('display');
        app(Actor::class)->as($this->admin, 'console', fn () => app(Catalog::class)->assignLocation($location, $screen->id));

        return $screen;
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role, 'active' => true]);
    }
}
