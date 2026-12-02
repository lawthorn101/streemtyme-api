<?php

namespace Tests;

use App\Models\Profile;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * A token scoped to this profile, the same shape ProfileController::
     * mintToken() issues. Tracking tests mint it directly rather than via
     * an extra HTTP round-trip through /profiles/{profile}/token, since
     * that flow is already covered by ProfileTest.
     */
    protected function profileToken(Profile $profile): string
    {
        return $profile->user->createToken('test', ['account', "profile:{$profile->id}"])->plainTextToken;
    }
}
