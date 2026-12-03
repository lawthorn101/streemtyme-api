<?php

namespace App\Services\Tmdb;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class TmdbClient
{
    protected function request(): PendingRequest
    {
        return Http::baseUrl(config('services.tmdb.base_url'))
            ->withToken(config('services.tmdb.read_access_token'))
            ->acceptJson();
    }

    protected function get(string $path, array $query = []): array
    {
        $response = $this->request()->get($path, $query);

        if ($response->failed()) {
            throw new RuntimeException(
                "TMDB request to [{$path}] failed with status {$response->status()}: {$response->body()}"
            );
        }

        return $response->json();
    }

    /**
     * Search movies and TV shows by free-text query. Live lookup, not cached.
     */
    public function searchMulti(string $query, int $page = 1): array
    {
        $results = $this->get('search/multi', ['query' => $query, 'page' => $page]);

        $results['results'] = array_values(array_filter(
            $results['results'] ?? [],
            fn (array $result) => in_array($result['media_type'] ?? null, ['movie', 'tv'], true)
        ));

        return $results;
    }

    /**
     * Title-only search, one media type at a time. Deliberately doesn't take
     * a year param - TMDB's own year filter on these endpoints is stricter
     * than useful (can drop a legitimate match over a one-year discrepancy
     * between data sources), so callers filter candidates by year
     * themselves from the full, unfiltered result list.
     */
    public function searchMovie(string $query): array
    {
        return $this->get('search/movie', ['query' => $query]);
    }

    public function searchTv(string $query): array
    {
        return $this->get('search/tv', ['query' => $query]);
    }

    public function movieDetails(int $tmdbId): array
    {
        return $this->get("movie/{$tmdbId}");
    }

    public function tvDetails(int $tmdbId): array
    {
        return $this->get("tv/{$tmdbId}");
    }

    public function tvSeason(int $tmdbId, int $seasonNumber): array
    {
        return $this->get("tv/{$tmdbId}/season/{$seasonNumber}");
    }

    /**
     * TV's own details response doesn't include imdb_id (unlike movies,
     * which do) - it's only on this separate endpoint.
     */
    public function tvExternalIds(int $tmdbId): array
    {
        return $this->get("tv/{$tmdbId}/external_ids");
    }

    public function watchProviders(string $type, int $tmdbId): array
    {
        return $this->get("{$type}/{$tmdbId}/watch/providers");
    }
}
