<?php

namespace App\Http\Controllers;

use App\Models\Profile;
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
}
