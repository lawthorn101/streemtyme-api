<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Title;
use App\Services\Omdb\OmdbSyncService;
use App\Services\Tmdb\TitleSyncService;
use App\Services\Tmdb\TmdbClient;
use Illuminate\Http\Request;

class TitleController extends Controller
{
    public function __construct(
        protected TmdbClient $tmdb,
        protected TitleSyncService $titleSync,
        protected OmdbSyncService $omdbSync,
    ) {}

    /**
     * Live search against TMDB - never cached, since a one-off search
     * shouldn't balloon the titles table with things nobody ends up
     * tracking. Only a title the caller then imports via store() is
     * persisted.
     */
    public function search(Request $request)
    {
        $data = $request->validate([
            'query' => ['required', 'string', 'max:255'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        return response()->json($this->tmdb->searchMulti($data['query'], $data['page'] ?? 1));
    }

    /**
     * Import (or refresh, if stale) one title from TMDB into our cache.
     * Idempotent - calling this again for the same tmdb_id/type just
     * returns the already-cached row until it goes stale, so it's a POST
     * in the sense of "ensure this exists", not "always create a new one".
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'tmdb_id' => ['required', 'integer'],
            'type' => ['required', 'string', 'in:movie,tv'],
        ]);

        $title = $this->titleSync->findOrFetchTitle($data['tmdb_id'], $data['type']);

        return response()->json($title, $title->wasRecentlyCreated ? 201 : 200);
    }

    public function show(Title $title)
    {
        $this->titleSync->ensureWatchProviders($title);
        $this->omdbSync->ensureRatings($title);

        return response()->json([
            ...$title->load('watchProviders')->toArray(),
            'links' => $title->titleLinks()->pluck('url', 'provider'),
        ]);
    }

    /**
     * Sync (if needed) and list every episode of one season. TV-only -
     * movies have no seasons.
     */
    public function episodes(Request $request, Title $title)
    {
        abort_if($title->type !== 'tv', 422, 'Only TV titles have episodes.');

        $data = $request->validate([
            'season' => ['required', 'integer', 'min:0'],
        ]);

        $this->titleSync->syncSeasonEpisodes($title, $data['season']);

        $episodes = $title->episodes()
            ->where('season_number', $data['season'])
            ->orderBy('episode_number')
            ->get();

        return response()->json($episodes);
    }
}
