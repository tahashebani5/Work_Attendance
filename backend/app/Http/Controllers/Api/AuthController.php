<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use App\Services\AttendanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends ApiController
{
    public function __construct(private AttendanceService $attendance) {}

    /** Login with email OR employee code. */
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'login' => ['required', 'string'],
            'password' => ['required', 'string'],
            'device_uid' => ['required', 'string', 'max:191'],
            'platform' => ['nullable', 'in:android,ios'],
            'model' => ['nullable', 'string', 'max:191'],
            'app_version' => ['nullable', 'string', 'max:50'],
            'fcm_token' => ['nullable', 'string'],
        ]);

        $user = User::query()
            ->where('email', $data['login'])
            ->orWhere('employee_code', $data['login'])
            ->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['login' => 'Wrong login or password.']);
        }

        if (! $user->is_active) {
            return response()->json(['message' => 'Your account is disabled.', 'code' => 'account_disabled'], 403);
        }

        $device = $this->attendance->registerDevice($user, $data);

        if (! $device->is_approved) {
            return response()->json([
                'message' => 'This is a new phone for your account. Your admin must approve it before you can use it.',
                'code' => 'device_not_approved',
            ], 403);
        }

        return response()->json([
            'token' => $user->createToken($data['device_uid'])->plainTextToken,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();
        $request->user()->devices()
            ->where('device_uid', $request->header('X-Device-Id'))
            ->update(['fcm_token' => null]);

        return response()->json(['message' => 'Logged out.']);
    }

    public function updateFcmToken(Request $request): JsonResponse
    {
        $data = $request->validate(['fcm_token' => ['required', 'string']]);

        $request->user()->devices()
            ->where('device_uid', $request->header('X-Device-Id'))
            ->update(['fcm_token' => $data['fcm_token']]);

        return response()->json(['message' => 'Saved.']);
    }
}
