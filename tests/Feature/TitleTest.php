<?php

namespace Tests\Feature;

use App\Models\Title;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TitleTest extends TestCase
{
    use RefreshDatabase;

    protected function accountToken(User $user): string
    {
        return $user->createToken('login', ['account'])->plainTextToken;
    }

    public function test_searching_titles_proxies_tmdb_live(): void
    {
        Http::fake([
            'api.themoviedb.org/3/search/multi*' => Http::response([
                'results' => [
                    ['id' => 1, 'media_type' => 'movie', 'title' => 'Inception'],
                    ['id' => 2, 'media_type' => 'person', 'name' => 'Someone'],
                ],
            ]),
        ]);

        $user = User::factory()->create();

        $response = $this->withToken($this->accountToken($user))
            ->getJson('/api/titles/search?query=inception')
            ->assertStatus(200);

        // The TmdbClient itself filters out non movie/tv results (e.g.
        // "person"), so only Inception should come through here.
        $response->assertJsonCount(1, 'results')
            ->assertJsonPath('results.0.title', 'Inception');
    }

    public function test_importing_a_movie_caches_it_from_tmdb(): void
    {
        Http::fake([
            'api.themoviedb.org/3/movie/27205' => Http::response([
                'title' => 'Inception',
                'overview' => 'A thief who steals corporate secrets...',
                'poster_path' => '/poster.jpg',
                'backdrop_path' => '/backdrop.jpg',
                'release_date' => '2010-07-15',
                'genres' => [['name' => 'Action'], ['name' => 'Sci-Fi']],
                'status' => 'Released',
                'runtime' => 148,
            ]),
        ]);

        $user = User::factory()->create();

        $this->withToken($this->accountToken($user))
            ->postJson('/api/titles', ['tmdb_id' => 27205, 'type' => 'movie'])
            ->assertStatus(201)
            ->assertJsonPath('name', 'Inception')
            ->assertJsonPath('runtime', 148);

        $this->assertDatabaseHas('titles', ['tmdb_id' => 27205, 'type' => 'movie', 'name' => 'Inception']);
    }

    public function test_importing_the_same_title_twice_does_not_duplicate_it(): void
    {
        Http::fake([
            'api.themoviedb.org/3/movie/27205' => Http::response(['title' => 'Inception', 'runtime' => 148]),
        ]);

        $user = User::factory()->create();
        $token = $this->accountToken($user);

        $this->withToken($token)->postJson('/api/titles', ['tmdb_id' => 27205, 'type' => 'movie'])
            ->assertStatus(201);

        $this->withToken($token)->postJson('/api/titles', ['tmdb_id' => 27205, 'type' => 'movie'])
            ->assertStatus(200);

        $this->assertDatabaseCount('titles', 1);
    }

    public function test_an_unauthenticated_request_cannot_import_a_title(): void
    {
        $this->postJson('/api/titles', ['tmdb_id' => 27205, 'type' => 'movie'])->assertStatus(401);
    }

    public function test_fetching_episodes_for_a_movie_is_rejected(): void
    {
        $title = Title::factory()->movie()->create();
        $user = User::factory()->create();

        $this->withToken($this->accountToken($user))
            ->getJson("/api/titles/{$title->id}/episodes?season=1")
            ->assertStatus(422);
    }

    public function test_showing_a_title_syncs_watch_providers_the_first_time(): void
    {
        Http::fake([
            'api.themoviedb.org/3/movie/*/watch/providers' => Http::response([
                'results' => [
                    'US' => [
                        'link' => 'https://www.themoviedb.org/movie/123-example/watch?locale=US',
                        'flatrate' => [
                            ['provider_name' => 'Netflix', 'logo_path' => '/netflix.jpg'],
                        ],
                    ],
                ],
            ]),
        ]);

        $title = Title::factory()->movie()->create();
        $user = User::factory()->create();

        $response = $this->withToken($this->accountToken($user))
            ->getJson("/api/titles/{$title->id}")
            ->assertStatus(200);

        $response->assertJsonCount(1, 'watch_providers')
            ->assertJsonPath('watch_providers.0.provider_name', 'Netflix')
            ->assertJsonPath('watch_providers.0.link', 'https://www.themoviedb.org/movie/123-example/watch?locale=US');

        $this->assertDatabaseCount('watch_providers', 1);
    }

    public function test_showing_a_title_does_not_resync_watch_providers_when_fresh(): void
    {
        Http::fake([
            'api.themoviedb.org/3/movie/*/watch/providers' => Http::response(['results' => []]),
        ]);

        $title = Title::factory()->movie()->create();
        $title->watchProviders()->create([
            'region' => 'US',
            'provider_name' => 'Netflix',
            'provider_type' => 'flatrate',
            'link' => 'https://www.themoviedb.org/movie/123-example/watch?locale=US',
            'tmdb_fetched_at' => now(),
        ]);
        $user = User::factory()->create();

        $this->withToken($this->accountToken($user))
            ->getJson("/api/titles/{$title->id}")
            ->assertStatus(200);

        Http::assertNothingSent();
        $this->assertDatabaseCount('watch_providers', 1);
    }

    public function test_showing_a_title_resyncs_watch_providers_missing_a_link_even_when_fresh(): void
    {
        Http::fake([
            'api.themoviedb.org/3/movie/*/watch/providers' => Http::response([
                'results' => [
                    'US' => [
                        'link' => 'https://www.themoviedb.org/movie/123-example/watch?locale=US',
                        'flatrate' => [
                            ['provider_name' => 'Netflix', 'logo_path' => '/netflix.jpg'],
                        ],
                    ],
                ],
            ]),
        ]);

        $title = Title::factory()->movie()->create();
        $title->watchProviders()->create([
            'region' => 'US',
            'provider_name' => 'Netflix',
            'provider_type' => 'flatrate',
            'link' => null,
            'tmdb_fetched_at' => now(),
        ]);
        $user = User::factory()->create();

        $response = $this->withToken($this->accountToken($user))
            ->getJson("/api/titles/{$title->id}")
            ->assertStatus(200);

        $response->assertJsonPath('watch_providers.0.link', 'https://www.themoviedb.org/movie/123-example/watch?locale=US');
    }

    public function test_fetching_episodes_for_a_season_syncs_and_returns_them(): void
    {
        Http::fake([
            'api.themoviedb.org/3/tv/*/season/1' => Http::response([
                'episodes' => [
                    ['id' => 1, 'season_number' => 1, 'episode_number' => 1, 'name' => 'Winter Is Coming'],
                    ['id' => 2, 'season_number' => 1, 'episode_number' => 2, 'name' => 'The Kingsroad'],
                ],
            ]),
        ]);

        $title = Title::factory()->tv()->create(['tmdb_id' => 1399]);
        $user = User::factory()->create();

        $response = $this->withToken($this->accountToken($user))
            ->getJson("/api/titles/{$title->id}/episodes?season=1")
            ->assertStatus(200);

        $response->assertJsonCount(2)
            ->assertJsonPath('0.name', 'Winter Is Coming')
            ->assertJsonPath('1.name', 'The Kingsroad');

        $this->assertDatabaseCount('episodes', 2);
    }
}
