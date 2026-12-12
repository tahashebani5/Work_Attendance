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
        ];
    }
}
