<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ProfileController;
use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

Route::middleware(['auth:sanctum', 'ability:account'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', fn (\Illuminate\Http\Request $request) => $request->user());

    Route::get('/profiles', [ProfileController::class, 'index']);
    Route::post('/profiles', [ProfileController::class, 'store']);

    // Must come before the /profiles/{profile} wildcard route below, or
    // Laravel matches "current" against {profile} first and tries (and
    // fails) to look up a profile with id "current".
    Route::middleware('profile')->get('/profiles/current', [ProfileController::class, 'current']);

    Route::get('/profiles/{profile}', [ProfileController::class, 'show']);
    Route::patch('/profiles/{profile}', [ProfileController::class, 'update']);
    Route::delete('/profiles/{profile}', [ProfileController::class, 'destroy']);
    Route::post('/profiles/{profile}/token', [ProfileController::class, 'mintToken']);
});
