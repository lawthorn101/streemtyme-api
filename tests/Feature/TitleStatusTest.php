<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Models\Title;
use App\Models\TitleStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TitleStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_tracking_a_title_for_the_first_time_creates_its_status(): void
    {
        $profile = Profile::factory()->create();
        $title = Title::factory()->create();

        $this->withToken($this->profileToken($profile))
            ->putJson("/api/titles/{$title->id}/status", ['status' => 'watching'])
            ->assertStatus(201)
            ->assertJsonPath('status', 'watching')
            ->assertJsonPath('is_favorite', false);
    }

    public function test_updating_an_already_tracked_title_reuses_the_same_row(): void
    {
        $profile = Profile::factory()->create();
        $title = Title::factory()->create();
        $token = $this->profileToken($profile);

        $this->withToken($token)->putJson("/api/titles/{$title->id}/status", ['status' => 'watching'])
            ->assertStatus(201);

        $this->withToken($token)->putJson("/api/titles/{$title->id}/status", [
            'status' => 'completed',
            'is_favorite' => true,
        ])->assertStatus(200)
            ->assertJsonPath('status', 'completed')
            ->assertJsonPath('is_favorite', true);

        $this->assertDatabaseCount('profile_title_status', 1);
    }

    public function test_an_untracked_titles_status_is_a_404_not_a_default(): void
    {
        $profile = Profile::factory()->create();
        $title = Title::factory()->create();

        $this->withToken($this->profileToken($profile))
            ->getJson("/api/titles/{$title->id}/status")
            ->assertStatus(404);
    }

    public function test_untracking_a_title_removes_its_status(): void
    {
        $profile = Profile::factory()->create();
        $title = Title::factory()->create();
        TitleStatus::factory()->for($profile)->for($title)->create();

        $this->withToken($this->profileToken($profile))
            ->deleteJson("/api/titles/{$title->id}/status")
            ->assertStatus(204);

        $this->assertDatabaseCount('profile_title_status', 0);
    }

    public function test_one_profiles_status_is_independent_of_another_profiles_status_on_the_same_title(): void
    {
        $title = Title::factory()->create();
        $profileA = Profile::factory()->create();
        $profileB = Profile::factory()->create();

        $this->withToken($this->profileToken($profileA))
            ->putJson("/api/titles/{$title->id}/status", ['status' => 'completed'])
            ->assertStatus(201);

        // Laravel's auth guard caches the resolved user/token across
        // multiple simulated requests within one test method - without
        // this, the next call would still resolve as profile A's token
        // instead of B's. Real traffic never hits this (see the same note
        // in ProfileTest::test_a_profile_token_cannot_be_reused...).
        $this->app['auth']->forgetGuards();

        // Profile B has never touched this title - must not see A's status.
        $this->withToken($this->profileToken($profileB))
            ->getJson("/api/titles/{$title->id}/status")
            ->assertStatus(404);
    }

    public function test_an_account_only_token_cannot_set_a_title_status(): void
    {
        $profile = Profile::factory()->create();
        $title = Title::factory()->create();

        $this->withToken($profile->user->createToken('login', ['account'])->plainTextToken)
            ->putJson("/api/titles/{$title->id}/status", ['status' => 'watching'])
            ->assertStatus(403);
    }

    public function test_an_invalid_status_value_is_rejected(): void
    {
        $profile = Profile::factory()->create();
        $title = Title::factory()->create();

        $this->withToken($this->profileToken($profile))
            ->putJson("/api/titles/{$title->id}/status", ['status' => 'binge_watching'])
            ->assertStatus(422);
    }

    public function test_the_watchlist_lists_everything_tracked_on_the_active_profile(): void
    {
        $profile = Profile::factory()->create();
        $watching = Title::factory()->create();
        $completed = Title::factory()->create();
        TitleStatus::factory()->for($profile)->for($watching)->create(['status' => 'watching']);
        TitleStatus::factory()->for($profile)->for($completed)->create(['status' => 'completed']);

        $response = $this->withToken($this->profileToken($profile))->getJson('/api/watchlist')->assertStatus(200);

        $response->assertJsonCount(2);
        $this->assertSame($completed->id, $response->json('0.title.id'));
        $this->assertSame($watching->id, $response->json('1.title.id'));
    }

    public function test_the_watchlist_can_be_filtered_by_status(): void
    {
        $profile = Profile::factory()->create();
        $watching = Title::factory()->create();
        $completed = Title::factory()->create();
        TitleStatus::factory()->for($profile)->for($watching)->create(['status' => 'watching']);
        TitleStatus::factory()->for($profile)->for($completed)->create(['status' => 'completed']);

        $this->withToken($this->profileToken($profile))
            ->getJson('/api/watchlist?status=watching')
            ->assertStatus(200)
            ->assertJsonCount(1)
            ->assertJsonPath('0.title.id', $watching->id);
    }

    public function test_the_watchlist_does_not_include_another_profiles_titles(): void
    {
        $profileA = Profile::factory()->create();
        $profileB = Profile::factory()->create();
        TitleStatus::factory()->for($profileB)->create();

        $this->withToken($this->profileToken($profileA))
            ->getJson('/api/watchlist')
            ->assertStatus(200)
            ->assertJsonCount(0);
    }
}
