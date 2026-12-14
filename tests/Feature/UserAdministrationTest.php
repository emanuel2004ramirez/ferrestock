<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UserAdministrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_lists_users_with_search_filters_and_server_pagination(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        User::factory()->count(16)->create(['name' => 'Caja turno mañana', 'role' => 'cashier', 'active' => true]);
        User::factory()->create(['name' => 'Excluir cuenta inactiva Caja', 'role' => 'cashier', 'active' => false]);
        User::factory()->create(['name' => 'Excluir cuenta bodega Caja', 'role' => 'warehouse', 'active' => true]);

        $this->actingAs($admin)->get('/usuarios?q=Caja&role=cashier&active=1&page=2')
            ->assertOk()->assertSee('Usuarios (16)')->assertSee('Página 2 de 2')->assertDontSee('Excluir cuenta');
        $this->getJson('/api/usuarios?q=Caja&role=cashier&active=1&page=2')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 16);
        $this->get('/usuarios?q=Caja', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertSee('Usuarios (18)')->assertDontSee('<html', false);
    }

    public function test_web_admin_creates_a_user_and_changes_access_with_audited_history(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $this->actingAs($admin)->get('/usuarios/crear')->assertOk()->assertSee('Crear usuario');
        $this->post('/usuarios', [
            'name' => 'Personal de tienda',
            'email' => 'tienda@example.test',
            'password' => 'example-password-2026',
            'role' => 'cashier',
        ])->assertRedirect();

        $account = User::where('email', 'tienda@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('example-password-2026', $account->password));
        $this->get('/usuarios/'.$account->id.'/acceso')->assertOk()->assertSee('Editar acceso');
        $this->patch('/usuarios/'.$account->id.'/acceso', ['role' => 'warehouse', 'active' => '0'])
            ->assertRedirect(route('users.edit', $account));
        $this->assertDatabaseHas('users', ['id' => $account->id, 'role' => 'warehouse', 'active' => false]);

        $this->get('/usuarios/'.$account->id.'/auditoria?action=access_changed')
            ->assertOk()->assertSee($admin->name)->assertSee('Caja · Activo')->assertSee('Bodega · Inactivo')
            ->assertDontSee('example-password-2026');
    }

    public function test_sanctum_admin_can_create_deactivate_and_reactivate_with_scoped_audit(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $adminToken = $admin->createToken('admin')->plainTextToken;
        $headers = ['Authorization' => 'Bearer '.$adminToken];
        $created = $this->postJson('/api/usuarios', [
            'name' => 'Personal de bodega',
            'email' => 'bodega@example.test',
            'password' => 'example-password-2026',
            'role' => 'warehouse',
        ], $headers)->assertCreated()->assertJsonPath('data.active', true)->assertJsonMissingPath('data.password');

        $account = User::findOrFail($created->json('data.id'));
        $first = $account->createToken('first');
        $second = $account->createToken('second');
        $otherAccount = User::factory()->create(['role' => 'cashier', 'active' => true]);
        $this->patchJson('/api/usuarios/'.$otherAccount->id.'/acceso', ['role' => 'warehouse', 'active' => true], $headers)->assertOk();
        Auth::forgetGuards();
        $this->patchJson('/api/usuarios/'.$account->id.'/acceso', ['role' => 'cashier', 'active' => false], $headers)
            ->assertOk()->assertJsonPath('data.active', false);
        $this->assertModelMissing($first->accessToken);
        $this->assertModelMissing($second->accessToken);

        Auth::forgetGuards();
        $this->getJson('/api/me', ['Authorization' => 'Bearer '.$first->plainTextToken])->assertUnauthorized();
        Auth::forgetGuards();
        $this->getJson('/api/usuarios/'.$account->id.'/auditoria', $headers)
            ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.before.role', 'warehouse')
            ->assertJsonPath('data.0.after.role', 'cashier')->assertJsonPath('data.0.actor.id', $admin->id)
            ->assertJsonPath('data.0.source', 'api')->assertJsonMissingPath('data.0.after.password');
        Auth::forgetGuards();
        $this->patchJson('/api/usuarios/'.$account->id.'/acceso', ['role' => 'cashier', 'active' => true], $headers)
            ->assertOk()->assertJsonPath('data.active', true);
        Auth::forgetGuards();
        $this->getJson('/api/me', ['Authorization' => 'Bearer '.$second->plainTextToken])->assertUnauthorized();
    }

    public function test_root_resets_a_password_and_closes_open_tokens(): void
    {
        $root = User::factory()->create(['role' => 'root', 'active' => true]);
        $cashier = User::factory()->create(['role' => 'cashier', 'active' => true]);
        $cashier->createToken('api');
        $fields = ['password' => 'Nueva-Clave-2026', 'password_confirmation' => 'Nueva-Clave-2026'];

        $this->actingAs($root)->get(route('users.edit', $cashier))->assertOk()->assertSee('Cambiar contraseña');
        $this->patch(route('users.password', $cashier), ['password' => 'corta', 'password_confirmation' => 'corta'])
            ->assertRedirect(route('users.edit', $cashier))->assertSessionHasErrors('password');
        $this->patch(route('users.password', $cashier), $fields)->assertSessionHasNoErrors()->assertRedirect(route('users.edit', $cashier));

        $this->assertTrue(Hash::check('Nueva-Clave-2026', $cashier->fresh()->password));
        $this->assertSame(0, $cashier->tokens()->count());
        $this->assertDatabaseHas('audit_logs', ['entity' => 'users', 'entity_id' => $cashier->id, 'action' => 'password_reset', 'actor_id' => $root->id]);
        $this->get(route('users.audit', $cashier))->assertOk()->assertSee('Cambio de contraseña');
    }

    public function test_an_admin_cannot_reset_passwords(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $cashier = User::factory()->create(['role' => 'cashier', 'active' => true]);
        $fields = ['password' => 'Nueva-Clave-2026', 'password_confirmation' => 'Nueva-Clave-2026'];

        $this->actingAs($admin)->get(route('users.edit', $cashier))->assertOk()->assertDontSee('Cambiar contraseña');
        $this->patch(route('users.password', $cashier), $fields)->assertForbidden();

        $this->assertFalse(Hash::check('Nueva-Clave-2026', $cashier->fresh()->password));
    }

    public function test_last_active_admin_cannot_be_disabled_or_demoted(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        User::factory()->create(['role' => 'admin', 'active' => false]);
        $this->actingAs($admin);

        $this->from(route('users.edit', $admin))
            ->patch('/usuarios/'.$admin->id.'/acceso', ['role' => 'admin', 'active' => '0'])
            ->assertSessionHasErrors('access');
        $this->patchJson('/api/usuarios/'.$admin->id.'/acceso', ['role' => 'cashier', 'active' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('access');
        $this->assertDatabaseHas('users', ['id' => $admin->id, 'role' => 'admin', 'active' => true]);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    #[DataProvider('deniedAccounts')]
    public function test_other_roles_and_inactive_admins_receive_forbidden(string $role, bool $active): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $actor = User::factory()->create(['role' => $role, 'active' => $active]);
        $this->actingAs($actor);
        $this->get('/usuarios')->assertForbidden();
        $this->post('/usuarios')->assertForbidden();
        $this->patch('/usuarios/'.$admin->id.'/acceso')->assertForbidden();
        $this->get('/usuarios/'.$admin->id.'/auditoria')->assertForbidden();

        Auth::guard('web')->forgetUser();
        $headers = ['Authorization' => 'Bearer '.$actor->createToken('forbidden-test')->plainTextToken];
        foreach (['GET /api/usuarios', 'POST /api/usuarios', 'PATCH /api/usuarios/'.$admin->id.'/acceso', 'GET /api/usuarios/'.$admin->id.'/auditoria'] as $route) {
            Auth::forgetGuards();
            [$method, $path] = explode(' ', $route, 2);
            $this->json($method, $path, [], $headers)->assertForbidden();
        }
    }

    public static function deniedAccounts(): array
    {
        return [
            'caja' => ['cashier', true],
            'bodega' => ['warehouse', true],
            'administrador inactivo' => ['admin', false],
        ];
    }

    public function test_guest_and_invalid_inputs_are_rejected(): void
    {
        $this->getJson('/api/usuarios')->assertUnauthorized();
        $this->get('/usuarios')->assertRedirect('/login');

        $admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $this->actingAs($admin)->postJson('/api/usuarios', [
            'name' => 'Cuenta duplicada',
            'email' => $admin->email,
            'password' => 'example-password-2026',
            'role' => 'cashier',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->patchJson('/api/usuarios/'.$admin->id.'/acceso', ['role' => 'other', 'active' => 'yes'])
            ->assertUnprocessable()->assertJsonValidationErrors(['role', 'active']);
        $this->getJson('/api/usuarios?active=yes')->assertUnprocessable()->assertJsonValidationErrors('active');
    }

    public function test_admin_can_deactivate_their_own_web_session_when_another_admin_is_active(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        User::factory()->create(['role' => 'admin', 'active' => true]);

        $this->actingAs($admin)->patch('/usuarios/'.$admin->id.'/acceso', ['role' => 'admin', 'active' => '0'])
            ->assertRedirect('/login');

        $this->assertGuest();
        $this->assertDatabaseHas('users', ['id' => $admin->id, 'active' => false]);
    }
}
