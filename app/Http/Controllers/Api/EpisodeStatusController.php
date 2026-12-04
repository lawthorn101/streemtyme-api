<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Episode;
use App\Models\EpisodeStatus;
use Illuminate\Http\Request;

class EpisodeStatusController extends Controller
{
    /**
     * Batched form of show() - the season view needs every episode's
     * watched state at once, and firing one request per episode doesn't
     * scale to a 20+ episode season. Takes whatever episode ids the caller
     * already has (e.g. from GET /titles/{title}/episodes) rather than a
     * season/title param, so it stays usable for any batch of episodes.
     */
    public function index(Request $request)
    {
        $data = $request->validate([
            'episode_ids' => ['required', 'array'],
            'episode_ids.*' => ['integer'],
        ]);

        $watchedIds = EpisodeStatus::query()
            ->where('profile_id', $this->activeProfile($request)->id)
            ->whereIn('episode_id', $data['episode_ids'])
            ->pluck('episode_id');

        return response()->json(['watched_episode_ids' => $watchedIds]);
    }

    /**
     * Unlike title status, an episode only has one meaningful state -
     * watched or not - so this always returns 200 with a boolean rather
     * than 404ing when there's no row. "Not yet watched" isn't a missing
     * resource, it's the default state.
     */
    public function show(Request $request, Episode $episode)
    {
        $status = $this->find($request, $episode);

        return response()->json([
            'watched' => (bool) $status,
            'watched_at' => $status?->created_at,
        ]);
    }

    public function update(Request $request, Episode $episode)
    {
        $status = EpisodeStatus::query()->firstOrCreate([
            'profile_id' => $this->activeProfile($request)->id,
            'episode_id' => $episode->id,
        ]);

        return response()->json(['watched' => true, 'watched_at' => $status->created_at]);
    }

    public function destroy(Request $request, Episode $episode)
    {
        $this->find($request, $episode)?->delete();

        return response()->json(status: 204);
    }

    protected function find(Request $request, Episode $episode): ?EpisodeStatus
    {
        return EpisodeStatus::query()
            ->where('profile_id', $this->activeProfile($request)->id)
            ->where('episode_id', $episode->id)
            ->first();
    }
}
