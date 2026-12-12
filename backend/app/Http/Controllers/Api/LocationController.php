<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\AreaExitResource;
use App\Http\Resources\SelfieRequestResource;
use App\Models\SelfieRequest;
use App\Models\AreaExit;
use App\Services\LocationTracker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class LocationController extends ApiController
{
    public function __construct(private LocationTracker $tracker) {}

    /**
     * Location report from the phone: a regular ping, or a geofence exit/enter event.
     * Ignored (but accepted) when the employee is not checked in.
     */
    public function ping(Request $request): JsonResponse
    {
        $request->validate($this->positionRules() + [
            'source' => ['nullable', 'in:ping,geofence_exit,geofence_enter'],
            'recorded_at' => ['nullable', 'date'],
        ]);

        $attendance = $request->user()->attendances()->open()->with('workLocation', 'user')->latest('check_in_at')->first();

        if (! $attendance || ! $attendance->workLocation) {
            return response()->json(['tracking' => false]);
        }

        $result = $this->tracker->record($attendance, $this->position($request), $request->input('source', 'ping'));

        return response()->json([
            'tracking' => true,
            'inside' => $result['inside'],
            'distance_meters' => $result['distance'],
            'open_exit' => $result['exit'] && $result['exit']->returned_at === null
                ? new AreaExitResource($result['exit']) : null,
            // Lets the app show the selfie alert even when push notifications are not set up.
            'pending_selfie' => ($selfie = $attendance->selfieRequests()->where('status', SelfieRequest::STATUS_PENDING)->where('due_at', '>', now())->latest()->first())
                ? new SelfieRequestResource($selfie) : null,
        ]);
    }

    public function exits(Request $request): AnonymousResourceCollection
    {
        return AreaExitResource::collection(
            $request->user()->areaExits()->latest('exited_at')->limit(30)->get()
        );
    }

    public function submitReason(Request $request, AreaExit $exit): JsonResponse
    {
        abort_unless($exit->user_id === $request->user()->id, 404);

        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:1000']]);

        if (in_array($exit->status, [AreaExit::STATUS_ACCEPTED, AreaExit::STATUS_REJECTED], true)) {
            return response()->json(['message' => 'This exit was already reviewed.'], 422);
        }

        $exit->update([
            'reason' => $data['reason'],
            'reason_at' => now(),
            'status' => AreaExit::STATUS_PENDING_REVIEW,
        ]);

        return response()->json([
            'message' => 'Reason sent to your admin.',
            'exit' => new AreaExitResource($exit),
        ]);
    }
}
