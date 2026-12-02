<?php

namespace Tests\Feature;

use App\Models\Episode;
use App\Models\EpisodeStatus;
use App\Models\Profile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EpisodeStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_unwatched_episode_reports_watched_false_not_a_404(): void
    {
        $profile = Profile::factory()->create();
        $episode = Episode::factory()->create();

        $this->withToken($this->profileToken($profile))
            ->getJson("/api/episodes/{$episode->id}/status")
            ->assertStatus(200)
            ->assertJsonPath('watched', false);
    }

    public function test_marking_an_episode_watched_creates_the_status(): void
    {
        $profile = Profile::factory()->create();
        $episode = Episode::factory()->create();

        $this->withToken($this->profileToken($profile))
            ->putJson("/api/episodes/{$episode->id}/status")
            ->assertStatus(200)
            ->assertJsonPath('watched', true);

        $this->assertDatabaseHas('profile_episode_status', [
            'profile_id' => $profile->id,
            'episode_id' => $episode->id,
        ]);
    }

    public function test_marking_an_already_watched_episode_again_does_not_duplicate_it(): void
    {
        $profile = Profile::factory()->create();
        $episode = Episode::factory()->create();
        $token = $this->profileToken($profile);

        $this->withToken($token)->putJson("/api/episodes/{$episode->id}/status")->assertStatus(200);
        $this->withToken($token)->putJson("/api/episodes/{$episode->id}/status")->assertStatus(200);

        $this->assertDatabaseCount('profile_episode_status', 1);
    }

    public function test_unmarking_a_watched_episode_removes_the_status(): void
    {
        $profile = Profile::factory()->create();
        $episode = Episode::factory()->create();
        EpisodeStatus::factory()->for($profile)->for($episode)->create();

        $this->withToken($this->profileToken($profile))
            ->deleteJson("/api/episodes/{$episode->id}/status")
            ->assertStatus(204);

        $this->assertDatabaseCount('profile_episode_status', 0);
    }

    public function test_an_account_only_token_cannot_mark_an_episode_watched(): void
    {
        $profile = Profile::factory()->create();
        $episode = Episode::factory()->create();

        $this->withToken($profile->user->createToken('login', ['account'])->plainTextToken)
            ->putJson("/api/episodes/{$episode->id}/status")
            ->assertStatus(403);
    }
}
