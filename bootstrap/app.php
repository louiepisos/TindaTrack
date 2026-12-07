<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

// Application bootstrap configuration
// Dari nag-configure sa routing, middleware, exception handling

return Application::configure(basePath: dirname(__DIR__))
    // Configure ang routing - kung asa ang web routes og console commands
    ->withRouting(
        web: __DIR__.'/../routes/web.php',      // Web routes para sa HTTP requests
        commands: __DIR__.'/../routes/console.php', // Console/CLI commands
        health: '/up',                           // Health check endpoint
    )
    // Configure ang middleware - request/response processing
    ->withMiddleware(function (Middleware $middleware) {
        // Mag-append og Inertia middleware sa web middleware group
        //  nag-enable sa Inertia.js functionality
        $middleware->web(append: [
            \App\Http\Middleware\HandleInertiaRequests::class,
            \App\Http\Middleware\EnsureActive::class,
        ]);
        // 'owner' = pages only the owner may open
        $middleware->alias([
            'owner' => \App\Http\Middleware\EnsureOwner::class,
            // 'store' = pages that need an open store
            'store' => \App\Http\Middleware\EnsureStore::class,
        ]);
        // behind ngrok / a hosting proxy the real scheme is https (needed for the phone camera)
        $middleware->trustProxies(at: '*');
    })
    // Configure exception handling
    ->withExceptions(function (Exceptions $exceptions) {
        // page was open too long: go back with a message, not an error screen
        $exceptions->respond(function ($response) {
            return $response->getStatusCode() === 419
                ? back(303)->with('error', 'The page was open too long. Please try again.')
                : $response;
        });
    })->create();
