<?php

use App\Http\Middleware\EnsureFullAdmin;
use App\Http\Middleware\EnsureIsAdmin;
use App\Http\Middleware\EnsureKnownDevice;
use App\Http\Middleware\SetLocale;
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
        $middleware->web(append: [SetLocale::class]);
        $middleware->alias([
            'admin' => EnsureIsAdmin::class,
            'admin.full' => EnsureFullAdmin::class,
            'device' => EnsureKnownDevice::class,
        ]);
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : route('admin.login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Business-rule messages ("outside the area", "too early"…) are not errors worth logging.
        $exceptions->dontReport(AttendanceException::class);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api', 'api/*') || $request->expectsJson(),
        );
    })->create();
