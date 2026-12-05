<?php

use App\Http\Controllers\Api\Admin\FilterProviderController as AdminFilterProviderController;
use App\Http\Controllers\Api\Admin\TitleLinkController as AdminTitleLinkController;
use App\Http\Controllers\Api\Admin\TitleReportController as AdminTitleReportController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\EpisodeStatusController;
use App\Http\Controllers\Api\FilterProviderController;
use App\Http\Controllers\Api\GoogleAuthController;
use App\Http\Controllers\Api\NoteController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\RatingController;
use App\Http\Controllers\Api\TitleController;
use App\Http\Controllers\Api\TitleReportController;
use App\Http\Controllers\Api\TitleStatusController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);
Route::post('/auth/google', [GoogleAuthController::class, 'login']);

Route::middleware(['auth:sanctum', 'ability:account'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', fn (\Illuminate\Http\Request $request) => $request->user());
    Route::patch('/user', [UserController::class, 'update']);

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

    // Catalog browsing: shared data, not profile-scoped, so an account
    // token works here too - no 'profile' middleware needed.
    Route::get('/titles/search', [TitleController::class, 'search']);
    Route::post('/titles', [TitleController::class, 'store']);
    Route::get('/titles/{title}', [TitleController::class, 'show']);
    Route::get('/titles/{title}/episodes', [TitleController::class, 'episodes']);
    Route::get('/filter-providers', [FilterProviderController::class, 'index']);

    // Tracking data: always scoped to the profile active on the token.
    Route::middleware('profile')->group(function () {
        Route::get('/watchlist', [TitleStatusController::class, 'index']);

        Route::get('/titles/{title}/status', [TitleStatusController::class, 'show']);
        Route::put('/titles/{title}/status', [TitleStatusController::class, 'update']);
        Route::delete('/titles/{title}/status', [TitleStatusController::class, 'destroy']);

        Route::get('/episodes/status', [EpisodeStatusController::class, 'index']);
        Route::get('/episodes/{episode}/status', [EpisodeStatusController::class, 'show']);
        Route::put('/episodes/{episode}/status', [EpisodeStatusController::class, 'update']);
        Route::delete('/episodes/{episode}/status', [EpisodeStatusController::class, 'destroy']);

        Route::get('/titles/{title}/rating', [RatingController::class, 'show']);
        Route::put('/titles/{title}/rating', [RatingController::class, 'update']);
        Route::delete('/titles/{title}/rating', [RatingController::class, 'destroy']);

        Route::get('/notes', [NoteController::class, 'index']);
        Route::post('/notes', [NoteController::class, 'store']);
        Route::get('/notes/{note}', [NoteController::class, 'show']);
        Route::patch('/notes/{note}', [NoteController::class, 'update']);
        Route::delete('/notes/{note}', [NoteController::class, 'destroy']);

        Route::post('/title-reports', [TitleReportController::class, 'store']);
    });

    // Admin dashboard: token must also carry the 'admin' ability (see
    // Controller::tokenAbilities), minted only for users.is_admin = true.
    Route::middleware('ability:admin')->prefix('admin')->group(function () {
        Route::get('/filter-providers', [AdminFilterProviderController::class, 'index']);
        Route::post('/filter-providers', [AdminFilterProviderController::class, 'store']);
        Route::patch('/filter-providers/{filterProvider}', [AdminFilterProviderController::class, 'update']);
        Route::delete('/filter-providers/{filterProvider}', [AdminFilterProviderController::class, 'destroy']);

        Route::get('/title-links', [AdminTitleLinkController::class, 'index']);
        Route::get('/title-links/search-titles', [AdminTitleLinkController::class, 'searchTitles']);
        Route::post('/title-links', [AdminTitleLinkController::class, 'store']);
        Route::patch('/title-links/{titleLink}', [AdminTitleLinkController::class, 'update']);
        Route::delete('/title-links/{titleLink}', [AdminTitleLinkController::class, 'destroy']);

        Route::get('/title-reports', [AdminTitleReportController::class, 'index']);
        Route::patch('/title-reports/{titleReport}', [AdminTitleReportController::class, 'update']);
    });
});
