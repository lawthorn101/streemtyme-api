<?php

namespace App\Services\Auth;

interface GoogleIdTokenVerifier
{
    /**
     * Verify a Google ID token (the JWT credential Google Identity Services
     * hands the frontend) and return its claims, or null if it doesn't
     * check out - bad signature, wrong audience, wrong issuer, or expired.
     *
     * @return array{sub: string, email: string, email_verified: bool, name: string}|null
     */
    public function verify(string $idToken): ?array;
}
