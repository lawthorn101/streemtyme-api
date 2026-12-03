<?php

namespace App\Services\Omdb;

use App\Models\Title;
use Carbon\Carbon;

class OmdbSyncService
{
    public function __construct(protected OmdbClient $omdb) {}

    /**
     * Sync IMDb/RT/Metascore ratings only if we've never fetched them or the
     * cache has gone stale - called from the title detail endpoint, same
     * on-demand pattern as TitleSyncService::ensureWatchProviders. Does
     * nothing for a title with no imdb_id (nothing to look up by).
     */
    public function ensureRatings(Title $title): void
    {
        if (! $title->imdb_id) {
            return;
        }

        if (! $title->omdb_fetched_at) {
            $this->syncRatings($title);
            return;
        }

        $staleAfterDays = (int) config('services.omdb.stale_after_days');

        if ($title->omdb_fetched_at->lte(Carbon::now()->subDays($staleAfterDays))) {
            $this->syncRatings($title);
        }
    }

    public function syncRatings(Title $title): void
    {
        $data = $this->omdb->byImdbId($title->imdb_id);

        $rottenTomatoes = collect($data['Ratings'] ?? [])
            ->firstWhere('Source', 'Rotten Tomatoes');

        $title->update([
            'imdb_rating' => $this->nullIfNotAvailable($data['imdbRating'] ?? null),
            'rotten_tomatoes_rating' => $this->nullIfNotAvailable($rottenTomatoes['Value'] ?? null),
            'metascore' => $this->nullIfNotAvailable($data['Metascore'] ?? null),
            'omdb_fetched_at' => now(),
        ]);
    }

    protected function nullIfNotAvailable(?string $value): ?string
    {
        return ($value === null || $value === 'N/A') ? null : $value;
    }
}
