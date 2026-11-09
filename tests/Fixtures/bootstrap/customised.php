<?php

use App\Http\Middleware\EnsureTeam;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php', // our public API
        commands: __DIR__.'/../routes/console.php',
        then: function () {
            // The shop's own route group
            Route::prefix('shop')->group(base_path('routes/shop.php'));
        },
    )
    ->withMiddleware(function (Middleware $mw) {
        // Our own guest redirect
        $mw->redirectGuestsTo(fn () => route('sign-in'));

        $mw->alias(['team' => EnsureTeam::class]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->respond(function ($response) {
            return $response; // our own handling
        });
    })->create();
