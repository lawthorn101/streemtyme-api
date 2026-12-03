<?php

namespace App\Services\Tmdb;

use App\Models\Episode;
use App\Models\Title;
use App\Models\WatchProvider;
use Carbon\Carbon;

class TitleSyncService
{
    public function __construct(protected TmdbClient $tmdb) {}

    /**
     * Get a cached Title, fetching/refreshing it from TMDB if missing or
     * stale (or always, if $force - e.g. an explicit admin-triggered resync).
     */
    public function findOrFetchTitle(int $tmdbId, string $type, bool $force = false): Title
    {
        $title = Title::query()->where('tmdb_id', $tmdbId)->where('type', $type)->first();

        if ($title && ! $force && ! $this->isStale($title)) {
            return $title;
        }

        $details = $type === 'movie'
            ? $this->tmdb->movieDetails($tmdbId)
            : $this->tmdb->tvDetails($tmdbId);

        if ($type === 'tv') {
            $details['imdb_id'] = $this->tmdb->tvExternalIds($tmdbId)['imdb_id'] ?? null;
        }

        return Title::query()->updateOrCreate(
            ['tmdb_id' => $tmdbId, 'type' => $type],
            $this->mapTitleAttributes($details, $type)
        );
    }

    protected function isStale(Title $title): bool
    {
        if (! $title->tmdb_last_fetched_at) {
            return true;
        }

        $staleAfterDays = (int) config('services.tmdb.stale_after_days');

        return $title->tmdb_last_fetched_at->lt(Carbon::now()->subDays($staleAfterDays));
    }

    protected function mapTitleAttributes(array $details, string $type): array
    {
        $isMovie = $type === 'movie';

        return [
            'imdb_id' => $details['imdb_id'] ?? null,
            'name' => $isMovie ? $details['title'] : $details['name'],
            'overview' => $details['overview'] ?? null,
            'poster_path' => $details['poster_path'] ?? null,
            'backdrop_path' => $details['backdrop_path'] ?? null,
            // TMDB sometimes omits this key entirely (not just an empty
            // string) for an unreleased/unannounced title - found by a test
            // exercising exactly that shape, which crashed with "Undefined
            // array key" before this used ?? instead of direct access.
            'release_date' => ($isMovie ? ($details['release_date'] ?? null) : ($details['first_air_date'] ?? null)) ?: null,
            'genres' => collect($details['genres'] ?? [])->pluck('name')->values()->all(),
            'status' => $details['status'] ?? null,
            'number_of_seasons' => $isMovie ? null : ($details['number_of_seasons'] ?? null),
            'number_of_episodes' => $isMovie ? null : ($details['number_of_episodes'] ?? null),
            'runtime' => $isMovie
                ? ($details['runtime'] ?? null)
                : ($details['episode_run_time'][0] ?? null),
            'tmdb_last_fetched_at' => now(),
        ];
    }

    /**
     * Fetch and cache every episode of one season for a TV title.
     *
     * @return \Illuminate\Support\Collection<int, Episode>
     */
    public function syncSeasonEpisodes(Title $title, int $seasonNumber): \Illuminate\Support\Collection
    {
        $season = $this->tmdb->tvSeason($title->tmdb_id, $seasonNumber);

        return collect($season['episodes'] ?? [])->map(
            fn (array $episode) => Episode::query()->updateOrCreate(
                [
                    'title_id' => $title->id,
                    'season_number' => $episode['season_number'],
                    'episode_number' => $episode['episode_number'],
                ],
                [
                    'tmdb_episode_id' => $episode['id'] ?? null,
                    'name' => $episode['name'] ?? null,
                    'overview' => $episode['overview'] ?? null,
                    // Same missing-key gap as release_date above - an
                    // unaired episode can omit air_date entirely, not just
                    // send it as an empty string.
                    'air_date' => ($episode['air_date'] ?? null) ?: null,
                    'still_path' => $episode['still_path'] ?? null,
                    'runtime' => $episode['runtime'] ?? null,
                ]
            )
        );
    }

    /**
     * Sync watch providers only if we've never fetched them or the cache has
     * gone stale - called from the title detail endpoint, so a page view
     * doesn't always cost a live TMDB call the way an explicit refresh
     * command should.
     */
    public function ensureWatchProviders(Title $title): void
    {
        $providers = $title->watchProviders;

        if ($providers->isEmpty()) {
            $this->syncWatchProviders($title);
            return;
        }

        // A row cached before the "link" column existed has it as null even
        // though it isn't actually stale by date - treat that as needing a
        // resync too, so already-cached titles self-heal on their next view
        // instead of waiting out the full staleness window.
        if ($providers->contains(fn (WatchProvider $provider) => $provider->link === null)) {
            $this->syncWatchProviders($title);
            return;
        }

        $staleAfterDays = (int) config('services.tmdb.stale_after_days');
        $latestFetch = $providers->max('tmdb_fetched_at');

        if (Carbon::parse($latestFetch)->lte(Carbon::now()->subDays($staleAfterDays))) {
            $this->syncWatchProviders($title);
        }
    }

    /**
     * Refresh every region's watch-provider listing for a title. Replaces
     * (rather than merges) the cached rows, since this is pure cache data.
     */
    public function syncWatchProviders(Title $title): void
    {
        $providers = $this->tmdb->watchProviders($title->type, $title->tmdb_id);

        $rows = [];
        $now = now();

        foreach ($providers['results'] ?? [] as $region => $regionData) {
            foreach (['flatrate', 'rent', 'buy', 'free', 'ads'] as $providerType) {
                foreach ($regionData[$providerType] ?? [] as $provider) {
                    $rows[] = [
                        'title_id' => $title->id,
                        'region' => $region,
                        'provider_name' => $provider['provider_name'],
                        'provider_logo_path' => $provider['logo_path'] ?? null,
                        'provider_type' => $providerType,
                        // TMDB's own "where to watch" page for this title/region - the
                        // same URL for every provider in the region, since TMDB doesn't
                        // expose each provider's own internal title id to link deeper.
                        'link' => $regionData['link'] ?? null,
                        'tmdb_fetched_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
        }

        WatchProvider::query()->where('title_id', $title->id)->delete();

        if ($rows !== []) {
            WatchProvider::query()->insert($rows);
        }
    }
}
