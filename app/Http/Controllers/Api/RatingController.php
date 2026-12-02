<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Rating;
use App\Models\Title;
use Illuminate\Http\Request;

class RatingController extends Controller
{
    public function show(Request $request, Title $title)
    {
        $rating = Rating::query()
            ->where('profile_id', $this->activeProfile($request)->id)
            ->where('title_id', $title->id)
            ->first();

        abort_unless($rating, 404, 'The active profile has not rated this title.');

        return response()->json($rating);
    }

    public function update(Request $request, Title $title)
    {
        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,10'],
        ]);

        $rating = Rating::query()->updateOrCreate(
            ['profile_id' => $this->activeProfile($request)->id, 'title_id' => $title->id],
            $data
        );

        $title->recomputeRatingAggregate();

        return response()->json($rating, $rating->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(Request $request, Title $title)
    {
        Rating::query()
            ->where('profile_id', $this->activeProfile($request)->id)
            ->where('title_id', $title->id)
            ->delete();

        $title->recomputeRatingAggregate();

        return response()->json(status: 204);
    }
}
