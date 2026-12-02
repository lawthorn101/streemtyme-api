<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserTest extends TestCase
{
    use RefreshDatabase;

    protected function accountToken(User $user): string
    {
        return $user->createToken('login', ['account'])->plainTextToken;
    }

    public function test_a_user_defaults_to_the_dark_theme(): void
    {
        $user = User::factory()->create();

        $this->assertSame('dark', $user->theme);
    }

    public function test_a_user_can_switch_their_theme(): void
    {
        $user = User::factory()->create();

        $this->withToken($this->accountToken($user))
            ->patchJson('/api/user', ['theme' => 'light'])
            ->assertStatus(200)
            ->assertJsonPath('theme', 'light');

        $this->assertSame('light', $user->fresh()->theme);
    }

    public function test_theme_must_be_light_or_dark(): void
    {
        $user = User::factory()->create();

        $this->withToken($this->accountToken($user))
            ->patchJson('/api/user', ['theme' => 'blue'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('theme');
    }
}
