<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_can_register(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.com',
            'password' => 'password123',
        ]);

        $response->assertStatus(201)
            ->assertJsonStructure(['user' => ['id', 'name', 'email'], 'token']);

        $this->assertDatabaseHas('users', ['email' => 'ada@example.com']);
    }

    public function test_registration_requires_a_unique_email(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $response = $this->postJson('/api/register', [
            'name' => 'Someone Else',
            'email' => 'taken@example.com',
            'password' => 'password123',
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_a_user_can_log_in_with_correct_credentials(): void
    {
        $user = User::factory()->create(['password' => bcrypt('correct-password')]);

        $response = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'correct-password',
        ]);

        $response->assertStatus(200)->assertJsonStructure(['user', 'token']);
    }

    public function test_login_fails_with_wrong_password(): void
    {
        $user = User::factory()->create(['password' => bcrypt('correct-password')]);

        $response = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_a_logged_in_user_can_fetch_their_own_user_record(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('login', ['account'])->plainTextToken;

        $response = $this->withToken($token)->getJson('/api/user');

        $response->assertStatus(200)->assertJsonPath('email', $user->email);
    }

    public function test_logout_invalidates_the_token(): void
    {
        $user = User::factory()->create();
        $newToken = $user->createToken('login', ['account']);
        $token = $newToken->plainTextToken;

        $this->withToken($token)->postJson('/api/logout')->assertStatus(200);

        // What actually matters - the token's row is gone, so no future
        // request can authenticate with it.
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $newToken->accessToken->id]);

        // This does NOT re-check via a second simulated HTTP call in the
        // same test: Laravel's auth guard caches the resolved user across
        // multiple requests within a single test method (there's no such
        // caching between separate real requests - every real request is
        // its own fresh PHP-FPM process), so a second getJson() call here
        // would misleadingly still succeed even though the token is gone.
        // Confirmed the real behavior is correct via a live curl check
        // against the actual server instead.
    }

    public function test_an_unauthenticated_request_is_rejected(): void
    {
        $this->getJson('/api/user')->assertStatus(401);
    }
}
