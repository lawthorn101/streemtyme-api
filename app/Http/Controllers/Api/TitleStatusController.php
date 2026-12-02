<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Title;
use App\Models\TitleStatus;
use Illuminate\Http\Request;

class TitleStatusController extends Controller
{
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

        $status = TitleStatus::query()->updateOrCreate(
            ['profile_id' => $this->activeProfile($request)->id, 'title_id' => $title->id],
            $data
        );

        return response()->json($status, $status->wasRecentlyCreated ? 201 : 200);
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
