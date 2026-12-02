<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Auth\GoogleIdTokenVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoogleAuthTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Stands in for the real Google verifier so these tests never make a
     * real network call or need a real signed ID token - they only care
     * about what the controller does with the claims it gets back.
     */
    private function fakeVerifierReturning(?array $claims): void
    {
        $this->app->instance(GoogleIdTokenVerifier::class, new class($claims) implements GoogleIdTokenVerifier
        {
            public function __construct(private readonly ?array $claims) {}

            public function verify(string $idToken): ?array
            {
                return $this->claims;
            }
        });
    }

    public function test_a_new_user_is_created_from_a_valid_google_credential(): void
    {
        $this->fakeVerifierReturning([
            'sub' => 'google-123',
            'email' => 'ada@example.com',
            'email_verified' => true,
            'name' => 'Ada Lovelace',
        ]);

        $response = $this->postJson('/api/auth/google', ['credential' => 'fake-jwt']);

        $response->assertStatus(200)->assertJsonStructure(['user' => ['id', 'name', 'email'], 'token']);

        $this->assertDatabaseHas('users', ['email' => 'ada@example.com', 'google_id' => 'google-123']);
    }

    public function test_an_existing_google_user_logs_back_in_without_duplicating(): void
    {
        $user = User::factory()->create(['email' => 'ada@example.com', 'google_id' => 'google-123']);

        $this->fakeVerifierReturning([
            'sub' => 'google-123',
            'email' => 'ada@example.com',
            'email_verified' => true,
            'name' => 'Ada Lovelace',
        ]);

        $response = $this->postJson('/api/auth/google', ['credential' => 'fake-jwt']);

        $response->assertStatus(200)->assertJsonPath('user.id', $user->id);
        $this->assertSame(1, User::query()->where('email', 'ada@example.com')->count());
    }

    public function test_an_existing_email_password_account_is_linked_rather_than_duplicated(): void
    {
        $user = User::factory()->create(['email' => 'ada@example.com']);

        $this->fakeVerifierReturning([
            'sub' => 'google-123',
            'email' => 'ada@example.com',
            'email_verified' => true,
            'name' => 'Ada Lovelace',
        ]);

        $response = $this->postJson('/api/auth/google', ['credential' => 'fake-jwt']);

        $response->assertStatus(200)->assertJsonPath('user.id', $user->id);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'google_id' => 'google-123']);
    }

    public function test_an_invalid_credential_is_rejected(): void
    {
        $this->fakeVerifierReturning(null);

        $response = $this->postJson('/api/auth/google', ['credential' => 'not-a-real-token']);

        $response->assertStatus(422)->assertJsonValidationErrors('credential');
    }
}
