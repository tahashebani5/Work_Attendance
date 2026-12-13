<?php

namespace App\Http\Controllers\Api;

use App\Models\OfflineSubmission;
use App\Services\OfflineSyncService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Receives a check-in or check-out the phone saved while it had no internet. */
class OfflineSyncController extends ApiController
{
    public function store(Request $request, OfflineSyncService $sync): JsonResponse
    {
        // The time of receipt is the base of the offline clock: take it before anything else.
        $receivedAt = CarbonImmutable::now();

        $request->validate($this->positionRules() + [
            'client_request_id' => ['required', 'string', 'max:64'],
            'type' => ['required', 'in:check_in,check_out'],
            'method' => ['nullable', 'in:auto'],
            'photo' => ['nullable', 'image', 'max:5120'],
            'photo_kind' => ['nullable', 'in:selfie,office'],
            'event_elapsed_ms' => ['required', 'integer', 'min:0'],
            'event_boot_id' => ['nullable', 'string', 'max:64'],
            'sync_elapsed_ms' => ['required', 'integer', 'min:0'],
            'sync_boot_id' => ['nullable', 'string', 'max:64'],
            'device_wall_time' => ['required', 'date'],
            'auto_time_enabled' => ['nullable', 'boolean'],
            'gps_fix_utc_ms' => ['nullable', 'integer', 'min:0'],
            'gps_fix_elapsed_ms' => ['nullable', 'integer', 'min:0'],
            'anchor' => ['nullable', 'array'],
            'anchor.server_time' => ['nullable', 'string', 'max:40'],
            'anchor.token' => ['nullable', 'string', 'max:128'],
            'anchor.elapsed_ms' => ['nullable', 'integer', 'min:0'],
            'anchor.boot_id' => ['nullable', 'string', 'max:64'],
        ]);

        $position = $this->position($request);
        $submission = $sync->sync($request->user(), $this->proof($request)['device'], [
            'client_request_id' => $request->input('client_request_id'),
            'type' => $request->input('type'),
            'method' => $request->input('method'),
            'photo_kind' => $request->input('photo_kind'),
            'latitude' => $position['latitude'],
            'longitude' => $position['longitude'],
            'accuracy' => $position['accuracy'],
            'is_mocked' => $position['is_mocked'],
            'clock' => $request->only([
                'event_elapsed_ms', 'event_boot_id', 'sync_elapsed_ms', 'sync_boot_id', 'device_wall_time',
                'auto_time_enabled', 'gps_fix_utc_ms', 'gps_fix_elapsed_ms', 'anchor',
            ]),
        ], $request->file('photo'), $receivedAt);

        return response()->json($this->result($submission));
    }

    /** The same answer every time the item is sent (no live values such as "worked so far"). */
    private function result(OfflineSubmission $s): array
    {
        $attendance = $s->attendance;

        return [
            'id' => $s->id,
            'status' => $s->status,
            'reject_code' => $s->reject_code,
            'resolved_at' => $s->resolved_at?->toIso8601String(),
            'attendance' => $attendance ? [
                'id' => $attendance->id,
                'work_date' => $attendance->work_date->toDateString(),
                'check_in_at' => $attendance->check_in_at?->toIso8601String(),
            ] : null,
        ];
    }
}
