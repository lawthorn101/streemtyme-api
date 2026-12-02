<?php

namespace App\Services\Auth;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use UnexpectedValueException;

class FirebaseGoogleIdTokenVerifier implements GoogleIdTokenVerifier
{
    private const CERTS_URL = 'https://www.googleapis.com/oauth2/v3/certs';

    private const ISSUERS = ['accounts.google.com', 'https://accounts.google.com'];

    public function verify(string $idToken): ?array
    {
        $keys = JWK::parseKeySet($this->fetchGoogleCerts());

        try {
            $payload = (array) JWT::decode($idToken, $keys);
        } catch (\Throwable $e) {
            Log::info('Rejected Google ID token: '.$e->getMessage());

            return null;
        }

        if (
            ! in_array($payload['iss'] ?? null, self::ISSUERS, true)
            || ($payload['aud'] ?? null) !== config('services.google.client_id')
            || empty($payload['sub'])
            || empty($payload['email'])
        ) {
            return null;
        }

        return [
            'sub' => $payload['sub'],
            'email' => $payload['email'],
            'email_verified' => (bool) ($payload['email_verified'] ?? false),
            'name' => $payload['name'] ?? $payload['email'],
        ];
    }

    /**
     * Google rotates these keys periodically but publishes a Cache-Control
     * max-age telling us how long they're good for - we just use a flat
     * hour, well under Google's own typical rotation window, rather than
     * parsing that header.
     */
    private function fetchGoogleCerts(): array
    {
        return Cache::remember('google_id_token_certs', 3600, function () {
            $response = Http::get(self::CERTS_URL);

            if ($response->failed()) {
                throw new UnexpectedValueException('Could not fetch Google certs.');
            }

            return $response->json();
        });
    }
}
