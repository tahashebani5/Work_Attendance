<?php

use App\Http\Middleware\EnsureAdminToken;
use App\Http\Middleware\EnsureFullAdminApi;
use App\Http\Middleware\EnsureKnownDevice;
use App\Services\AttendanceException;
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
        // Railway (and most hosts) put the app behind a proxy that handles HTTPS.
        $middleware->trustProxies(at: '*');
        $middleware->alias([
            // Admin API, used by the separate admin dashboard web app (../dashboard).
            'admin.token' => EnsureAdminToken::class,
            'admin.full' => EnsureFullAdminApi::class,
            // Employee API, used by the Flutter app.
            'device' => EnsureKnownDevice::class,
        ]);
        // There is no web sign-in page any more: everything that needs a sign-in is API (401 JSON).
        $middleware->redirectGuestsTo(fn (Request $request) => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Business-rule messages ("outside the area", "too early"…) are not errors worth logging.
        $exceptions->dontReport(AttendanceException::class);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api', 'api/*') || $request->expectsJson(),
        );
    })->create();
