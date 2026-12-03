<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FilterProvider;
use App\Models\Title;
use App\Models\TitleLink;
use App\Models\TitleStatus;
use Illuminate\Http\Request;

class TitleStatusController extends Controller
{
    /**
     * Everything tracked on the active profile, for the watchlist view -
     * optionally narrowed to one status (e.g. the "Watching" tab) and/or
     * one streaming service (e.g. "Netflix").
     *
     * Every item gets a computed `matched_providers` list (which curated
     * filter services it's streamable on) regardless of whether `provider`
     * was passed, so the frontend can render per-item service badges too,
     * not just use them for filtering.
     */
    public function index(Request $request)
    {
        $data = $request->validate([
            'status' => ['sometimes', 'string', 'in:plan_to_watch,watching,completed,dropped'],
            'provider' => ['sometimes', 'string', 'exists:filter_providers,name,use_provider,1'],
        ]);

        $query = TitleStatus::query()
            ->where('profile_id', $this->activeProfile($request)->id)
            ->with('title.watchProviders')
            ->orderByDesc('updated_at');

        if (isset($data['status'])) {
            $query->where('status', $data['status']);
        }

        $items = $query->get();

        $filterProviderNames = FilterProvider::where('use_provider', true)->orderBy('display_order')->pluck('name');
        $linksByTmdbId = TitleLink::query()
            ->whereIn('tmdb_id', $items->pluck('title.tmdb_id')->unique())
            ->get()
            ->groupBy(fn ($link) => "{$link->tmdb_id}|{$link->type}");

        foreach ($items as $item) {
            $title = $item->title;
            $linkedProviderNames = ($linksByTmdbId->get("{$title->tmdb_id}|{$title->type}") ?? collect())
                ->pluck('provider');

            $item->setAttribute(
                'matched_providers',
                $title->matchedProviders($filterProviderNames, $linkedProviderNames),
            );
        }

        if (isset($data['provider'])) {
            $items = $items->filter(
                fn ($item) => $item->matched_providers->contains($data['provider']),
            )->values();
        }

        return response()->json($items);
    }

    public function show(Request $request, Title $title)
    {
        $status = TitleStatus::query()
            ->where('profile_id', $this->activeProfile($request)->id)
            ->where('title_id', $title->id)
            ->first();

        abort_unless($status, 404, 'This title is not tracked on the active profile yet.');

        return response()->json($status);
    }

    /**
     * Set (creating if needed) this title's status for the active profile.
     * A PUT, not a PATCH - it fully replaces the tracked state in one call,
     * which is what makes it safe to be the same endpoint for both the
     * first-time "start tracking this" and later status changes.
     */
    public function update(Request $request, Title $title)
    {
        $data = $request->validate([
            'status' => ['required', 'string', 'in:plan_to_watch,watching,completed,dropped'],
            'is_favorite' => ['sometimes', 'boolean'],
        ]);

        $status = TitleStatus::query()->firstOrNew(
            ['profile_id' => $this->activeProfile($request)->id, 'title_id' => $title->id]
        );
        $wasRecentlyCreated = ! $status->exists;

        // On a brand-new row, is_favorite falls back to its column default
        // (false) explicitly, rather than relying on the database to apply
        // it: fill() + save() only sends the columns actually set on the
        // model, and an unset attribute reads back as null in the response
        // until the model is reloaded from the database.
        if ($wasRecentlyCreated && ! array_key_exists('is_favorite', $data)) {
            $data['is_favorite'] = false;
        }

        $status->fill($data)->save();

        return response()->json($status, $wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(Request $request, Title $title)
    {
        TitleStatus::query()
            ->where('profile_id', $this->activeProfile($request)->id)
            ->where('title_id', $title->id)
            ->delete();

        return response()->json(status: 204);
    }
}
