<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Api\Admin\AuthController;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin API (used by the separate admin dashboard web app): only admins and department managers,
 * and only with a token made by the admin login (a phone token can't open the admin API).
 */
class EnsureAdminToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();

        if (! $user || ! $token || $token->name !== AuthController::TOKEN_NAME || ! $user->canUseAdminPanel()) {
            return response()->json(['message' => __('Admins only.'), 'code' => 'admins_only'], 403);
        }

        return $next($request);
    }
}
