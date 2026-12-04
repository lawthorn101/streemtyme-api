<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Profile;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function index(Request $request)
    {
        return response()->json($request->user()->profiles);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'avatar_color' => ['nullable', 'string', 'max:7'],
            'pin' => ['nullable', 'string', 'min:4', 'max:4'],
        ]);

        $profile = $request->user()->profiles()->create($data);

        return response()->json($profile, 201);
    }

    public function show(Request $request, Profile $profile)
    {
        $this->authorizeOwnership($request, $profile);

        return response()->json($profile);
    }

    public function update(Request $request, Profile $profile)
    {
        $this->authorizeOwnership($request, $profile);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'avatar_color' => ['sometimes', 'nullable', 'string', 'max:7'],
            'pin' => ['sometimes', 'nullable', 'string', 'min:4', 'max:4'],
        ]);

        $profile->update($data);

        return response()->json($profile);
    }

    public function destroy(Request $request, Profile $profile)
    {
        $this->authorizeOwnership($request, $profile);

        $profile->delete();

        return response()->json(status: 204);
    }

    /**
     * Mint a new token scoped to this profile. The active profile for any
     * subsequent request is carried entirely by the token's abilities
     * (see ResolveActiveProfile) rather than server-side session state.
     *
     * Built on top of tokenAbilities(), not a bare ['account', ...] literal
     * - this token *replaces* the caller's stored token client-side (see
     * Auth.ensureProfileToken), so if it dropped 'admin' here, viewing the
     * watchlist would silently demote an admin's session the moment they
     * landed on it.
     */
    public function mintToken(Request $request, Profile $profile)
    {
        $this->authorizeOwnership($request, $profile);

        $abilities = [...$this->tokenAbilities($request->user()), "profile:{$profile->id}"];
        $token = $request->user()->createToken("profile:{$profile->id}", $abilities)->plainTextToken;

        return response()->json(['token' => $token, 'profile' => $profile]);
    }

    /**
     * The profile currently active on this token, resolved by the `profile`
     * middleware. Doubles as a sanity-check endpoint for the frontend.
     */
    public function current(Request $request)
    {
        return response()->json($request->attributes->get('profile'));
    }

    protected function authorizeOwnership(Request $request, Profile $profile): void
    {
        abort_unless($profile->user_id === $request->user()->id, 403, 'This profile does not belong to you.');
    }
}
