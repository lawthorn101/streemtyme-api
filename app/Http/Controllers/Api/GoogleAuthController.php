<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\GoogleIdTokenVerifier;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class GoogleAuthController extends Controller
{
    public function __construct(private readonly GoogleIdTokenVerifier $verifier) {}

    public function login(Request $request)
    {
        $data = $request->validate([
            'credential' => ['required', 'string'],
        ]);

        $claims = $this->verifier->verify($data['credential']);

        if (! $claims) {
            throw ValidationException::withMessages([
                'credential' => ['Google sign-in could not be verified.'],
            ]);
        }

        $user = User::query()->where('google_id', $claims['sub'])->first();

        if (! $user) {
            // An existing email/password account signing in with Google for
            // the first time gets linked rather than duplicated.
            $user = User::query()->where('email', $claims['email'])->first();

            if ($user) {
                $user->update(['google_id' => $claims['sub']]);
            } else {
                $user = User::query()->create([
                    'name' => $claims['name'],
                    'email' => $claims['email'],
                    'google_id' => $claims['sub'],
                ]);
            }
        }

        $token = $user->createToken('login', $this->tokenAbilities($user))->plainTextToken;

        return response()->json(['user' => $user, 'token' => $token]);
    }
}
