<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_is_shown_to_guests(): void
    {
        $this->get('/login')->assertOk()->assertSee('Masuk');
    }

    public function test_valid_login_redirects_to_dashboard(): void
    {
        $user = $this->operator(['email' => 'op@test.com', 'password' => 'secret123']);

        $this->post('/login', ['email' => 'op@test.com', 'password' => 'secret123'])
            ->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
    }

    public function test_invalid_login_is_rejected_with_a_message(): void
    {
        $this->operator(['email' => 'op@test.com', 'password' => 'secret123']);

        $this->from('/login')->post('/login', ['email' => 'op@test.com', 'password' => 'wrong'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_guests_are_redirected_to_login(): void
    {
        foreach (['/dashboard', '/shipments', '/shipments/create', '/notifications'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
    }

    public function test_logout_ends_the_session(): void
    {
        $this->actingAs($this->customer())->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_public_registration_always_creates_a_customer(): void
    {
        $this->post('/register', [
            'name' => 'Sneaky', 'email' => 'sneaky@test.com',
            'password' => 'password123', 'password_confirmation' => 'password123',
            'role' => 'admin', // must be ignored
        ])->assertRedirect('/dashboard');

        $this->assertSame('customer', User::where('email', 'sneaky@test.com')->first()->role->value);
    }

    public function test_registration_validates_input(): void
    {
        $this->post('/register', ['name' => '', 'email' => 'not-an-email', 'password' => 'short'])
            ->assertSessionHasErrors(['name', 'email', 'password']);
    }

    // ---- API --------------------------------------------------------------

    public function test_api_login_returns_a_token(): void
    {
        $this->customer(['email' => 'c@test.com', 'password' => 'secret123']);

        $this->postJson('/api/login', ['email' => 'c@test.com', 'password' => 'secret123'])
            ->assertOk()->assertJsonStructure(['success', 'token', 'user' => ['id', 'email', 'role']]);
    }

    public function test_api_login_with_wrong_password_is_401(): void
    {
        $this->customer(['email' => 'c@test.com', 'password' => 'secret123']);

        $this->postJson('/api/login', ['email' => 'c@test.com', 'password' => 'nope'])
            ->assertStatus(401)->assertJson(['success' => false]);
    }

    public function test_api_requires_a_token(): void
    {
        $this->getJson('/api/shipments')->assertStatus(401)->assertJson(['success' => false]);
        $this->getJson('/api/user')->assertStatus(401);
    }

    public function test_api_register_creates_a_customer_and_returns_a_token(): void
    {
        $this->postJson('/api/register', [
            'name' => 'New One', 'email' => 'new@test.com', 'role' => 'admin',
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertCreated()->assertJsonPath('user.role', 'customer')->assertJsonStructure(['token']);
    }

    public function test_api_token_works_and_logout_revokes_it(): void
    {
        $this->customer(['email' => 'c@test.com', 'password' => 'secret123']);
        $token = $this->postJson('/api/login', ['email' => 'c@test.com', 'password' => 'secret123'])->json('token');

        $this->withToken($token)->getJson('/api/user')->assertOk()->assertJsonPath('data.email', 'c@test.com');

        $this->withToken($token)->postJson('/api/logout')->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
