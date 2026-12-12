<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_web_login_and_logout_protect_the_start_page(): void
    {
        $password = Str::random(24);
        $user = User::factory()->create(['password' => $password]);

        $this->get('/inicio')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('name="_token"', false);
        $this->post('/login', ['email' => $user->email, 'password' => 'incorrecta'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/login', ['email' => $user->email, 'password' => $password])
            ->assertRedirect('/inicio');
        $this->assertAuthenticatedAs($user);
        $this->get('/login')->assertRedirect('/inicio');
        $this->get('/inicio')->assertOk()->assertSee($user->name);

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->get('/inicio')->assertRedirect('/login');
    }

    public function test_api_login_issues_an_expiring_token_and_logout_revokes_only_that_token(): void
    {
        $this->freezeSecond();
        $password = Str::random(24);
        $user = User::factory()->create(['password' => $password]);
        $otherToken = $user->createToken('other', ['*'], now()->addHours(2))->accessToken;
        $this->getJson('/api/me')->assertUnauthorized();
        $this->postJson('/api/logout')->assertUnauthorized();

        $response = $this->postJson('/api/login', ['email' => $user->email, 'password' => $password])
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('expires_at', now()->addHours(2)->toIso8601String());
        $token = $response->json('token');
        $storedToken = PersonalAccessToken::findToken($token);
        $this->assertTrue($storedToken->expires_at->equalTo(now()->addHours(2)));
        $this->assertNotSame($token, $storedToken->token);

        Auth::forgetGuards();
        $this->getJson('/api/me', ['Authorization' => 'Bearer '.$token])
            ->assertOk()
            ->assertExactJson($user->only(['id', 'name', 'email']));

        Auth::forgetGuards();
        $this->postJson('/api/logout', [], ['Authorization' => 'Bearer '.$token])->assertNoContent();
        $this->assertModelMissing($storedToken);
        $this->assertModelExists($otherToken);

        Auth::forgetGuards();
        $this->getJson('/api/me', ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
    }

    public function test_api_refuses_an_expired_token(): void
    {
        $token = User::factory()->create()->createToken('expired', ['*'], now()->subMinute());

        $this->getJson('/api/me', ['Authorization' => 'Bearer '.$token->plainTextToken])
            ->assertUnauthorized();
    }

    public function test_api_login_validates_credentials_and_limits_attempts(): void
    {
        $user = User::factory()->create();
        $this->postJson('/api/login', [])->assertUnprocessable()->assertJsonValidationErrors(['email', 'password']);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/login', ['email' => $user->email, 'password' => 'incorrecta'])
                ->assertUnauthorized();
        }

        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'incorrecta'])
            ->assertTooManyRequests();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_inactive_users_cannot_log_in_or_obtain_tokens(): void
    {
        $password = Str::random(24);
        $user = User::factory()->create(['password' => $password, 'role' => 'cashier', 'active' => false]);
        $credentials = ['email' => $user->email, 'password' => $password];
        $this->post('/login', $credentials)->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->postJson('/api/login', $credentials)->assertUnauthorized();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
