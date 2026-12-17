<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // 'admin' alias (EnsureUserIsAdmin) intentionally removed here: it was
        // never referenced by any route (all admin-only routes use
        // 'role:administrator' via EnsureUserHasRole instead), so keeping it
        // registered was dead wiring. The class itself is left in place at
        // app/Http/Middleware/EnsureUserIsAdmin.php in case you want to
        // delete it yourself; nothing else in the app depends on it.
        $middleware->alias([
            'active' => \App\Http\Middleware\EnsureUserIsActive::class,
            'role' => \App\Http\Middleware\EnsureUserHasRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
    })->create();
