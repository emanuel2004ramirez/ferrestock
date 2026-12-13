<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_sees_the_public_presentation_with_a_link_to_sign_in(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertViewIs('presentacion')
            ->assertSee(route('login'), false)
            ->assertDontSee(route('inicio'), false);
    }

    public function test_a_signed_in_user_sees_a_link_to_the_panel(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/')
            ->assertOk()
            ->assertSee(route('inicio'), false)
            ->assertDontSee(route('login'), false);
    }
}
