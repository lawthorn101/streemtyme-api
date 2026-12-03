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
