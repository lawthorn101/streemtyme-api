<?php

namespace App\Http\Middleware;

use App\Models\Profile;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves which Profile a request is acting as, from the current Sanctum
 * token's abilities (a "profile:{id}" ability, minted by
 * ProfileController::mintToken()) rather than any server-side session state.
 * This keeps the API stateless: the token itself carries the active profile.
 */
class ResolveActiveProfile
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->user()?->currentAccessToken();
        $profileAbility = collect($token?->abilities ?? [])
            ->first(fn (string $ability) => str_starts_with($ability, 'profile:'));

        if (! $profileAbility) {
            abort(403, 'This token has no active profile selected. Call POST /api/profiles/{profile}/token first.');
        }

        // str()->after() returns a Stringable object, not a plain string -
        // (int) can't cast that directly, so pull the string out first.
        $profileId = (int) str($profileAbility)->after('profile:')->toString();
        $profile = Profile::query()->find($profileId);

        // Defense in depth: the token could only ever have been minted for a
        // profile the user owns, but we re-verify here rather than trust the
        // token's claim blindly.
        if (! $profile || $profile->user_id !== $request->user()->id) {
            abort(403, 'Active profile on this token is no longer valid.');
        }

        $request->attributes->set('profile', $profile);

        return $next($request);
    }
}
