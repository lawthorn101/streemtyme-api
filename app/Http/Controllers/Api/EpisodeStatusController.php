<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Episode;
use App\Models\EpisodeStatus;
use Illuminate\Http\Request;

class EpisodeStatusController extends Controller
{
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
