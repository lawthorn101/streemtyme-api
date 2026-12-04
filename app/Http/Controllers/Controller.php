<?php

namespace App\Http\Controllers;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Http\Request;

abstract class Controller
{
    /**
     * The profile active on the current request's token, resolved by the
     * `profile` middleware. Every controller that reads/writes
     * profile-scoped data (status, ratings, notes) routes through this
     * instead of trusting any profile_id a client might send.
     */
    protected function activeProfile(Request $request): Profile
    {
        return $request->attributes->get('profile');
    }

    /**
     * Abilities a freshly-minted login token should carry. An admin user's
     * token additionally carries 'admin', on top of the usual 'account' -
     * additive, not a replacement, so it still works against every plain
     * account-scoped route too. Shared by every login path (password,
     * Google) so none of them can drift out of sync on this.
     */
    protected function tokenAbilities(User $user): array
    {
        return $user->is_admin ? ['account', 'admin'] : ['account'];
    }
}
