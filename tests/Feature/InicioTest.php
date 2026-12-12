<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class InicioTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('roles')]
    public function test_active_user_sees_their_role_and_the_private_navigation(?string $role, string $label): void
    {
        $user = User::factory()->create(['role' => $role, 'active' => true]);

        $response = $this->actingAs($user)->get(route('inicio'));

        $response->assertOk()
            ->assertSee('aria-label="Navegación de '.$label.'"', false)
            ->assertSee('aria-current="page"', false)
            ->assertSee($user->email)
            ->assertSee('action="'.route('logout').'" method="POST"', false)
            ->assertSee('name="_token"', false);
    }

    public static function roles(): array
    {
        return [
            'administración' => ['admin', 'Administración'],
            'caja' => ['cashier', 'Caja'],
            'bodega' => ['warehouse', 'Bodega'],
            'cuenta sin rol' => [null, 'Sin rol asignado'],
        ];
    }

    public function test_deactivated_user_with_an_existing_session_cannot_open_inicio(): void
    {
        $user = User::factory()->create(['role' => 'cashier', 'active' => false]);

        $this->actingAs($user)->get(route('inicio'))->assertForbidden();
    }

    public function test_inicio_displays_feedback_escaped_and_with_an_alert_role(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'active' => true]);
        $message = 'No se pudo guardar <el registro>.';

        $response = $this->actingAs($user)
            ->withSession(['error' => $message])
            ->get(route('inicio'));

        $response->assertOk()
            ->assertSee('role="alert"', false)
            ->assertSee($message)
            ->assertDontSee($message, false);
    }

    public function test_form_field_links_the_validation_error_and_can_keep_help_text(): void
    {
        $message = 'Ingresa una cantidad válida.';
        $this->withViewErrors(['quantity' => [$message]]);

        $view = $this->blade('<x-ui.input name="quantity" label="Cantidad" type="number" aria-describedby="quantity-help" />');

        $view->assertSee('for="quantity"', false)
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('aria-describedby="quantity-help quantity-error"', false)
            ->assertSee('id="quantity-error"', false)
            ->assertSee($message);
    }

    public function test_table_labels_its_scroll_region_and_can_render_an_empty_state(): void
    {
        $view = $this->blade(<<<'BLADE'
            <x-ui.table caption="Resultados">
                <x-slot:head><tr><th scope="col">Nombre</th></tr></x-slot:head>
                <tr><td><x-ui.empty-state title="Sin resultados" /></td></tr>
            </x-ui.table>
            BLADE);

        $view->assertSee('aria-label="Resultados" tabindex="0"', false)
            ->assertSee('<caption>Resultados</caption>', false)
            ->assertSee('Sin resultados');
    }
}
