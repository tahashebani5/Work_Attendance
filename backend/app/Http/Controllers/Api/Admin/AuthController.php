<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\AdminPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * @tags Admin · Auth
 */
class AuthController extends Controller
{
    /** Name of every admin dashboard token (phone tokens are named after the phone id). */
    public const TOKEN_NAME = 'admin-dashboard';

    /**
     * Sign in to the admin dashboard. Admins and department managers only.
     *
     * @unauthenticated
     */
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['nullable', 'boolean'],
        ]);

        $user = User::where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password) || ! $user->canUseAdminPanel()) {
            throw ValidationException::withMessages(['email' => __('Wrong email or password.')]);
        }

        $hours = $request->boolean('remember') ? 24 * 14 : 12;
        $token = $user->createToken(self::TOKEN_NAME, ['admin'], now()->addHours($hours));

        // Old, expired dashboard tokens are of no use: clean them up.
        $user->tokens()->where('name', self::TOKEN_NAME)->where('expires_at', '<', now())->delete();

        return response()->json([
            'token' => $token->plainTextToken,
            'expires_at' => AdminPresenter::time($token->accessToken->expires_at),
            'user' => AdminPresenter::viewer($user),
        ]);
    }

    /** The signed-in admin or manager. */
    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => AdminPresenter::viewer($request->user())]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => __('Signed out.')]);
    }

    /** Change the signed-in user's own password. Other dashboard sessions are signed out. */
    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'max:100', 'confirmed', 'different:current_password'],
        ]);

        $user = $request->user();
        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => __('The current password is wrong.')]);
        }

        $user->forceFill(['password' => $data['password']])->save();
        $user->tokens()->where('name', self::TOKEN_NAME)->whereKeyNot($user->currentAccessToken()->getKey())->delete();
        AuditLog::record('password_changed', $user, [], $user->name);

        return response()->json(['message' => __('Password changed.')]);
    }
}
