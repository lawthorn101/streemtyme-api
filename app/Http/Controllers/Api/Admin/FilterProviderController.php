<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\FilterProvider;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admin CRUD over filter_providers - the full list, active and inactive
 * alike, unlike the public FilterProviderController which only ever
 * returns the active ones. Replaces manually running
 * `php artisan filter-providers:toggle` on the server for this.
 */
class FilterProviderController extends Controller
{
    public function index()
    {
        return response()->json(
            FilterProvider::query()->orderBy('display_order')->get(),
        );
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('filter_providers', 'name')],
            'domains' => ['sometimes', 'nullable', 'array'],
            'domains.*' => ['string', 'max:255'],
            'display_order' => ['sometimes', 'integer', 'min:0'],
            'use_provider' => ['sometimes', 'boolean'],
        ]);

        $data['display_order'] ??= (FilterProvider::query()->max('display_order') ?? -1) + 1;
        $data['use_provider'] ??= true;

        $provider = FilterProvider::query()->create($data);

        return response()->json($provider, 201);
    }

    public function update(Request $request, FilterProvider $filterProvider)
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255', Rule::unique('filter_providers', 'name')->ignore($filterProvider->id)],
            'domains' => ['sometimes', 'nullable', 'array'],
            'domains.*' => ['string', 'max:255'],
            'display_order' => ['sometimes', 'integer', 'min:0'],
            'use_provider' => ['sometimes', 'boolean'],
        ]);

        $filterProvider->update($data);

        return response()->json($filterProvider);
    }

    public function destroy(FilterProvider $filterProvider)
    {
        $filterProvider->delete();

        return response()->json(status: 204);
    }
}
