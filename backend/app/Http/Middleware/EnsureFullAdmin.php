<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Settings pages (areas, shifts, rules, departments…) are for admins only, not managers. */
class EnsureFullAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->isAdmin(), 403, __('Only admins can open this page.'));

        return $next($request);
    }
}
