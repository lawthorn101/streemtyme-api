<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Title;
use App\Models\TitleLink;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Admin CRUD over title_links (manually-curated deep links, e.g. the
 * Apple TV / Amazon batches matched via scripts/match-apple-links.py).
 * Replaces running scripts/set-title-link.py by hand on the server.
 */
class TitleLinkController extends Controller
{
    /**
     * Joined against titles (same tmdb_id/type key title_links is keyed by)
     * so the admin UI can show a human title instead of a bare tmdb_id.
     * Optional ?q= matches either the title name or the provider name.
     */
    public function index(Request $request)
    {
        $data = $request->validate([
            'q' => ['sometimes', 'string', 'max:255'],
        ]);

        $query = DB::table('title_links')
            ->leftJoin('titles', function ($join) {
                $join->on('titles.tmdb_id', '=', 'title_links.tmdb_id')
                    ->on('titles.type', '=', 'title_links.type');
            })
            ->select(
                'title_links.id',
                'title_links.tmdb_id',
                'title_links.type',
                'title_links.provider',
                'title_links.url',
                'title_links.created_at',
                'titles.name',
                'titles.poster_path',
                'titles.release_date',
            )
            ->orderBy('titles.name');

        if (isset($data['q'])) {
            $query->where(function ($q) use ($data) {
                $q->where('titles.name', 'like', "%{$data['q']}%")
                    ->orWhere('title_links.provider', 'like', "%{$data['q']}%");
            });
        }

        return response()->json($query->get());
    }

    /**
     * Local-catalog title search for the "add a link" picker - title_links
     * only ever makes sense for a title we already track, unlike the public
     * /titles/search which hits live TMDB to import something new.
     */
    public function searchTitles(Request $request)
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'max:255'],
        ]);

        $titles = Title::query()
            ->where('name', 'like', "%{$data['q']}%")
            ->orderBy('name')
            ->limit(20)
            ->get(['tmdb_id', 'type', 'name', 'release_date', 'poster_path']);

        return response()->json($titles);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'tmdb_id' => ['required', 'integer'],
            'type' => ['required', 'string', 'in:movie,tv'],
            'provider' => ['required', 'string', 'max:255'],
            'url' => ['required', 'string', 'max:2048', 'url'],
        ]);

        $link = TitleLink::query()->updateOrCreate(
            ['tmdb_id' => $data['tmdb_id'], 'type' => $data['type'], 'provider' => $data['provider']],
            ['url' => $data['url']],
        );

        return response()->json($link, $link->wasRecentlyCreated ? 201 : 200);
    }

    public function update(Request $request, TitleLink $titleLink)
    {
        $data = $request->validate([
            'provider' => [
                'sometimes', 'string', 'max:255',
                Rule::unique('title_links', 'provider')
                    ->where('tmdb_id', $titleLink->tmdb_id)
                    ->where('type', $titleLink->type)
                    ->ignore($titleLink->id),
            ],
            'url' => ['sometimes', 'string', 'max:2048', 'url'],
        ]);

        $titleLink->update($data);

        return response()->json($titleLink);
    }

    public function destroy(TitleLink $titleLink)
    {
        $titleLink->delete();

        return response()->json(status: 204);
    }
}
