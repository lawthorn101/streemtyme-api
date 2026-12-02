<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Models\Title;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RatingTest extends TestCase
{
    use RefreshDatabase;

    public function test_rating_a_title_creates_it_and_updates_the_titles_aggregate(): void
    {
        $profile = Profile::factory()->create();
        $title = Title::factory()->create(['avg_rating' => null, 'rating_count' => 0]);

        $this->withToken($this->profileToken($profile))
            ->putJson("/api/titles/{$title->id}/rating", ['rating' => 8])
            ->assertStatus(201)
            ->assertJsonPath('rating', 8);

        $title->refresh();
        $this->assertEquals(8, (float) $title->avg_rating);
        $this->assertEquals(1, $title->rating_count);
    }

    public function test_the_aggregate_averages_across_every_profiles_rating(): void
    {
        $title = Title::factory()->create();
        $profileA = Profile::factory()->create();
        $profileB = Profile::factory()->create();

        $this->withToken($this->profileToken($profileA))
            ->putJson("/api/titles/{$title->id}/rating", ['rating' => 10])
            ->assertStatus(201);

        // See the same note in TitleStatusTest - the auth guard caches the
        // resolved token across requests within one test method, which
        // would otherwise make this next call still act as profile A.
        $this->app['auth']->forgetGuards();

        $this->withToken($this->profileToken($profileB))
            ->putJson("/api/titles/{$title->id}/rating", ['rating' => 6])
            ->assertStatus(201);

        $title->refresh();
        $this->assertEquals(8, (float) $title->avg_rating);
        $this->assertEquals(2, $title->rating_count);
    }

    public function test_re_rating_a_title_updates_the_same_row_and_the_aggregate(): void
    {
        $profile = Profile::factory()->create();
        $title = Title::factory()->create();
        $token = $this->profileToken($profile);

        $this->withToken($token)->putJson("/api/titles/{$title->id}/rating", ['rating' => 4])->assertStatus(201);
        $this->withToken($token)->putJson("/api/titles/{$title->id}/rating", ['rating' => 9])
            ->assertStatus(200)
            ->assertJsonPath('rating', 9);

        $this->assertDatabaseCount('ratings', 1);
        $title->refresh();
        $this->assertEquals(9, (float) $title->avg_rating);
    }

    public function test_a_rating_outside_one_to_ten_is_rejected(): void
    {
        $profile = Profile::factory()->create();
        $title = Title::factory()->create();

        $this->withToken($this->profileToken($profile))
            ->putJson("/api/titles/{$title->id}/rating", ['rating' => 11])
            ->assertStatus(422);
    }

    public function test_removing_a_rating_recomputes_the_aggregate_back_to_null(): void
    {
        $profile = Profile::factory()->create();
        $title = Title::factory()->create();
        $token = $this->profileToken($profile);

        $this->withToken($token)->putJson("/api/titles/{$title->id}/rating", ['rating' => 7])->assertStatus(201);
        $this->withToken($token)->deleteJson("/api/titles/{$title->id}/rating")->assertStatus(204);

        $title->refresh();
        $this->assertNull($title->avg_rating);
        $this->assertEquals(0, $title->rating_count);
    }

    public function test_fetching_a_rating_that_does_not_exist_is_a_404(): void
    {
        $profile = Profile::factory()->create();
        $title = Title::factory()->create();

        $this->withToken($this->profileToken($profile))
            ->getJson("/api/titles/{$title->id}/rating")
            ->assertStatus(404);
    }

    public function test_an_account_only_token_cannot_rate_a_title(): void
    {
        $profile = Profile::factory()->create();
        $title = Title::factory()->create();

        $this->withToken($profile->user->createToken('login', ['account'])->plainTextToken)
            ->putJson("/api/titles/{$title->id}/rating", ['rating' => 5])
            ->assertStatus(403);
    }
}
