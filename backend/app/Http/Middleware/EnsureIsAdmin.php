<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Admin panel: admins and department managers. Settings pages also use EnsureFullAdmin. */
class EnsureIsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->canUseAdminPanel()) {
            Auth::logout();

            return redirect()->route('admin.login')->withErrors(['email' => __('Admins only.')]);
        }

        return $next($request);
    }
}
