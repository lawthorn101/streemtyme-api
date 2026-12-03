<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FilterProvider;

class FilterProviderController extends Controller
{
    /**
     * The ordered list of streaming services offered as a watchlist filter.
     * Shared catalog data, not profile-scoped - same as /titles/search.
     */
    public function index()
    {
        return response()->json(FilterProvider::orderBy('display_order')->get(['name']));
    }
}
