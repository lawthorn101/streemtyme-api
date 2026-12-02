<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // This is an API-only backend with no web login page. Without this,
        // an unauthenticated request that doesn't explicitly send
        // "Accept: application/json" (plenty of real clients won't) crashes
        // with a 500 instead of a clean 401, because the framework's
        // default Authenticate middleware tries to build a redirect to a
        // named 'login' route that doesn't exist in this app.
        $middleware->redirectGuestsTo(fn () => null);

        $middleware->alias([
            'profile' => \App\Http\Middleware\ResolveActiveProfile::class,
            // Sanctum's ability-checking middleware isn't auto-registered
            // under Laravel 11+'s bootstrap/app.php middleware system (that
            // only happened under the old Kernel-based setup), so it has to
            // be aliased explicitly here, the same as our own 'profile' alias.
            'ability' => \Laravel\Sanctum\Http\Middleware\CheckForAnyAbility::class,
            'abilities' => \Laravel\Sanctum\Http\Middleware\CheckAbilities::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
