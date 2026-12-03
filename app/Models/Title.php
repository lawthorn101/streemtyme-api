<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Title extends Model
{
    use HasFactory;

    protected $fillable = [
        'tmdb_id',
        'imdb_id',
        'type',
        'name',
        'overview',
        'poster_path',
        'backdrop_path',
        'release_date',
        'genres',
        'status',
        'number_of_seasons',
        'number_of_episodes',
        'runtime',
        'avg_rating',
        'rating_count',
        'tmdb_last_fetched_at',
        'imdb_rating',
        'rotten_tomatoes_rating',
        'metascore',
        'omdb_fetched_at',
    ];

    protected function casts(): array
    {
        return [
            'genres' => 'array',
            'release_date' => 'date',
            'tmdb_last_fetched_at' => 'datetime',
            'avg_rating' => 'decimal:2',
            'omdb_fetched_at' => 'datetime',
        ];
    }

    public function episodes(): HasMany
    {
        return $this->hasMany(Episode::class);
    }

    public function watchProviders(): HasMany
    {
        return $this->hasMany(WatchProvider::class);
    }

    public function titleStatuses(): HasMany
    {
        return $this->hasMany(TitleStatus::class);
    }

    public function ratings(): HasMany
    {
        return $this->hasMany(Rating::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(Note::class);
    }

    /**
     * Our own manually-curated provider links (Amazon, Netflix, Apple, ...).
     * Not a normal Eloquent relation: title_links is keyed by tmdb_id/type,
     * not titles.id, so this data survives a TMDB-cache purge/re-import of
     * this row (see TitleLink for why).
     */
    public function titleLinks()
    {
        return TitleLink::where('tmdb_id', $this->tmdb_id)->where('type', $this->type);
    }

    /**
     * Which curated filter providers (see FilterProvider) this title is
     * available to *stream* on. A provider "counts" either via an exact
     * title_links match or a TMDB watch_providers family-prefix match (so
     * "Apple TV" also catches TMDB's "Apple TV Plus"/"Apple TV Amazon
     * Channel", same convention as the frontend's isRedundantWithCuratedLink).
     *
     * Deliberately streaming-only (flatrate/free/ads watch_providers types) -
     * "available to buy" is a different concern, already covered by the
     * separate Amazon Associates search link, not this filter.
     *
     * Takes both lists as params rather than querying them itself - callers
     * fetch title_links and the filter_providers list once per request, not
     * once per title, to avoid an N+1 when listing many titles at once.
     *
     * @param  \Illuminate\Support\Collection<int, string>  $filterProviderNames
     * @param  \Illuminate\Support\Collection<int, string>  $linkedProviderNames  this title's own title_links provider names
     * @return \Illuminate\Support\Collection<int, string>
     */
    /**
     * Same region this app actually shows (title-detail.ts's own
     * PROVIDER_REGION) - watch_providers stores every region TMDB returns,
     * not just this one, so matching without this filter would also match
     * on other countries' services.
     */
    public const PROVIDER_REGION = 'US';

    public function matchedProviders($filterProviderNames, $linkedProviderNames)
    {
        $watchProviderNames = $this->watchProviders
            ->where('region', self::PROVIDER_REGION)
            ->whereIn('provider_type', ['flatrate', 'free', 'ads'])
            ->pluck('provider_name');

        return $filterProviderNames->filter(
            fn (string $provider) => $linkedProviderNames->contains($provider)
                || $watchProviderNames->contains(fn (string $name) => str_starts_with($name, $provider))
        )->values();
    }

    /**
     * Recompute avg_rating/rating_count from the ratings table. Called after
     * any rating is created, updated, or deleted - these columns are a
     * denormalized cache for fast reads (e.g. a title list view), not the
     * source of truth, which is always the ratings table itself.
     */
    public function recomputeRatingAggregate(): void
    {
        $aggregate = $this->ratings()->selectRaw('avg(rating) as avg_rating, count(*) as rating_count')->first();

        $this->update([
            'avg_rating' => $aggregate->avg_rating,
            'rating_count' => $aggregate->rating_count ?? 0,
        ]);
    }
}
