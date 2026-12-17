<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * @tags Admin · Settings
 */
class SettingsController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json([
            'data' => collect(array_keys(Setting::DEFAULTS))->mapWithKeys(fn ($key) => [$key => Setting::get($key)])->all(),
        ]);
    }

    /** Save the system settings. Every change is written to the permanent log with the reason. */
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            Setting::ATTENDANCE_MODE => ['required', 'in:manual,auto'],
            Setting::CHECK_IN_PHOTO => ['required', 'in:required,off'],
            Setting::CHECK_IN_PHOTO_KIND => ['required', 'in:selfie,office'],
            Setting::OFFLINE_CHECK_IN => ['required', 'in:on,off'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ]);

        DB::transaction(function () use ($data) {
            foreach (array_keys(Setting::DEFAULTS) as $key) {
                Setting::put($key, $data[$key], $data['reason']);
            }
        });

        return response()->json(['message' => __('Settings saved.')]);
    }
}
