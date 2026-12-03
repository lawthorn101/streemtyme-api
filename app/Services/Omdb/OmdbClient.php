<?php

namespace App\Services\Omdb;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class OmdbClient
{
    /**
     * Look up a title by its IMDb id. Returns OMDb's raw response, e.g.
     * imdbRating ("8.5" or "N/A"), Metascore ("75" or "N/A"), and a Ratings
     * array that may include a "Rotten Tomatoes" source with a "92%" value.
     */
    public function byImdbId(string $imdbId): array
    {
        $response = Http::baseUrl(config('services.omdb.base_url'))
            ->acceptJson()
            ->get('/', [
                'i' => $imdbId,
                'apikey' => config('services.omdb.key'),
            ]);

        if ($response->failed()) {
            throw new RuntimeException(
                "OMDb request for [{$imdbId}] failed with status {$response->status()}: {$response->body()}"
            );
        }

        $data = $response->json();

        if (($data['Response'] ?? null) === 'False') {
            throw new RuntimeException("OMDb returned an error for [{$imdbId}]: ".($data['Error'] ?? 'unknown error'));
        }

        return $data;
    }
}
