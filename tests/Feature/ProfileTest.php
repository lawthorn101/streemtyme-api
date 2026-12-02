<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function accountToken(User $user): string
    {
        return $user->createToken('login', ['account'])->plainTextToken;
    }

    public function test_a_user_can_create_and_list_their_own_profiles(): void
    {
        $user = User::factory()->create();
        $token = $this->accountToken($user);

        $this->withToken($token)->postJson('/api/profiles', ['name' => 'Kids'])
            ->assertStatus(201)
            ->assertJsonPath('name', 'Kids');

        $this->withToken($token)->getJson('/api/profiles')
            ->assertStatus(200)
            ->assertJsonCount(1);
    }

    public function test_a_user_cannot_view_another_users_profile(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $profile = Profile::factory()->for($owner)->create();

        $this->withToken($this->accountToken($intruder))
            ->getJson("/api/profiles/{$profile->id}")
            ->assertStatus(403);
    }

    public function test_a_user_cannot_mint_a_token_for_another_users_profile(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $profile = Profile::factory()->for($owner)->create();

        $this->withToken($this->accountToken($intruder))
            ->postJson("/api/profiles/{$profile->id}/token")
            ->assertStatus(403);
    }

    public function test_minting_a_profile_token_and_using_it_resolves_the_active_profile(): void
    {
        $user = User::factory()->create();
        $profile = Profile::factory()->for($user)->create(['name' => 'Main']);

        $mint = $this->withToken($this->accountToken($user))
            ->postJson("/api/profiles/{$profile->id}/token")
            ->assertStatus(200)
            ->json();

        // Laravel's auth guard caches the resolved user/token across
        // multiple simulated requests within one test method - without
        // this, the second call below would incorrectly still resolve as
        // the first (account-only) token. Real traffic never hits this,
        // since every real request is its own fresh PHP-FPM process (see
        // the same note in AuthTest::test_logout_invalidates_the_token()).
        $this->app['auth']->forgetGuards();

        $this->withToken($mint['token'])
            ->getJson('/api/profiles/current')
            ->assertStatus(200)
            ->assertJsonPath('id', $profile->id)
            ->assertJsonPath('name', 'Main');
    }

    public function test_an_account_only_token_cannot_access_profile_scoped_routes(): void
    {
        $user = User::factory()->create();
        Profile::factory()->for($user)->create();

        $this->withToken($this->accountToken($user))
            ->getJson('/api/profiles/current')
            ->assertStatus(403);
    }

    public function test_a_profile_token_cannot_be_reused_to_act_as_a_different_profile(): void
    {
        $user = User::factory()->create();
        $profileA = Profile::factory()->for($user)->create();
        $profileB = Profile::factory()->for($user)->create();

        $tokenForA = $this->withToken($this->accountToken($user))
            ->postJson("/api/profiles/{$profileA->id}/token")
            ->json('token');

        $this->app['auth']->forgetGuards();

        // Even though both profiles belong to the same user, a token minted
        // for profile A should never resolve as profile B.
        $this->withToken($tokenForA)
            ->getJson('/api/profiles/current')
            ->assertJsonPath('id', $profileA->id)
            ->assertJsonMissing(['id' => $profileB->id]);
    }
}
