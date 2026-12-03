<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FilterProvider;

class FilterProviderController extends Controller
{
    /**
     * The ordered list of active streaming services offered as a watchlist
     * filter. Shared catalog data, not profile-scoped - same as
     * /titles/search. A filter_providers row with use_provider=false (e.g.
     * a discovered service nobody wants shown) is deliberately excluded
     * here rather than deleted, so a later filter-providers:sync re-run
     * doesn't just bring it back.
     */
    public function index()
    {
        return response()->json(
            FilterProvider::where('use_provider', true)->orderBy('display_order')->get(['name']),
        );
    }
}
