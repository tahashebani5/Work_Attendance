<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

abstract class ApiController extends Controller
{
    /** Position fields shared by check-in, check-out, pings and selfies. */
    protected function positionRules(): array
    {
        return [
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0'],
            'is_mocked' => ['nullable', 'boolean'],
        ];
    }

    protected function position(Request $request): array
    {
        return [
            'latitude' => (float) $request->input('latitude'),
            'longitude' => (float) $request->input('longitude'),
            'accuracy' => $request->filled('accuracy') ? round((float) $request->input('accuracy'), 1) : null,
            'is_mocked' => $request->boolean('is_mocked'),
            'recorded_at' => $request->input('recorded_at'),
            'sent_late' => $request->boolean('sent_late'),
        ];
    }

    /** Extra proof of presence sent with check-in / check-out. */
    protected function proofRules(): array
    {
        return [
            'qr_code' => ['nullable', 'string', 'max:120'],
            'wifi_bssid' => ['nullable', 'string', 'max:40'],
            'is_rooted' => ['nullable', 'boolean'],
            'is_emulator' => ['nullable', 'boolean'],
        ];
    }

    protected function proof(Request $request): array
    {
        $device = $request->user()->devices()->where('device_uid', (string) $request->header('X-Device-Id'))->first();
        if ($device && ($request->has('is_rooted') || $request->has('is_emulator'))) {
            $device->forceFill([
                'is_rooted' => $request->boolean('is_rooted'),
                'is_emulator' => $request->boolean('is_emulator'),
            ])->saveQuietly();
        }

        return [
            'qr_code' => $request->input('qr_code'),
            'wifi_bssid' => $request->input('wifi_bssid'),
            'device' => $device,
        ];
    }
}
