<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Settings endpoints (areas, shifts, rules, departments…) are for admins only, not department managers. */
class EnsureFullAdminApi
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->isAdmin()) {
            return response()->json(['message' => __('Only admins can open this page.'), 'code' => 'admins_only'], 403);
        }

        return $next($request);
    }
}
