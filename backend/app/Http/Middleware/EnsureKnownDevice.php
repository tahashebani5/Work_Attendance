<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every employee API call must come from the employee's approved phone
 * (header X-Device-Id), so one account can't be used on a friend's phone.
 */
class EnsureKnownDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user->is_active) {
            return response()->json(['message' => 'Your account is disabled.', 'code' => 'account_disabled'], 403);
        }

        $device = $user->devices()->where('device_uid', (string) $request->header('X-Device-Id'))->first();

        if (! $device || ! $device->is_approved) {
            return response()->json([
                'message' => 'This phone is not approved for your account. Ask your admin to approve it.',
                'code' => 'device_not_approved',
            ], 403);
        }

        $device->forceFill(['last_seen_at' => now()])->saveQuietly();

        return $next($request);
    }
}
