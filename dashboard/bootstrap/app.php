<?php

use App\Http\Middleware\RequireApiSession;
use App\Services\ApiException;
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
        $middleware->trustProxies(at: '*');
        $middleware->alias([
            'api.session' => RequireApiSession::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontReport(ApiException::class);

        // Every answer of the backend API that is not a success ends up here.
        $exceptions->render(function (ApiException $e, Request $request) {
            // Signed out on the server (token expired or removed): back to the sign-in page.
            if ($e->status === 401) {
                $request->session()->forget(['api_token', 'api_user', 'api_badges']);

                return redirect()->route('login')->withErrors(['email' => 'انتهت جلستك، الرجاء تسجيل الدخول مرة أخرى.']);
            }

            // Form errors: back to the form, with the messages under each field.
            if ($e->status === 422) {
                return back()->withErrors($e->errors ?: ['form' => $e->getMessage()])->withInput($request->except(['password', 'password_confirmation', 'current_password', 'face_photo']));
            }

            // A wrong action on a page (e.g. an employee can't be checked out): show it on the same page.
            if (in_array($e->status, [400, 409, 429], true) && $request->isMethod('post')) {
                return back()->withErrors(['form' => $e->getMessage()])->withInput();
            }

            $view = match ($e->status) {
                403 => 'errors.403',
                404 => 'errors.404',
                0 => 'errors.api-down',
                default => 'errors.api',
            };

            return response()->view($view, ['exception' => $e], $e->status ?: 503);
        });
    })->create();
