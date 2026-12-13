<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\SelfieRequestResource;
use App\Models\SelfieRequest;
use App\Services\FaceMatcher;
use App\Services\GeoService;
use App\Services\SelfieService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SelfieController extends ApiController
{
    public function __construct(private SelfieService $selfies, private GeoService $geo, private FaceMatcher $faces) {}

    public function pending(Request $request): JsonResponse
    {
        $selfie = $request->user()->selfieRequests()
            ->where('status', SelfieRequest::STATUS_PENDING)
            ->where('due_at', '>', now())
            ->latest()
            ->first();

        return response()->json(['data' => $selfie ? new SelfieRequestResource($selfie) : null]);
    }

    public function submit(Request $request, SelfieRequest $selfieRequest): JsonResponse
    {
        abort_unless($selfieRequest->user_id === $request->user()->id, 404);

        $request->validate($this->positionRules() + [
            'photo' => ['required', 'image', 'max:5120'],
            'liveness_passed' => ['nullable', 'boolean'],
        ]);

        if ($selfieRequest->status !== SelfieRequest::STATUS_PENDING) {
            return response()->json(['message' => 'This selfie request is closed.', 'code' => 'selfie_closed'], 422);
        }

        // One minute of tolerance for slow uploads.
        if (now()->gt($selfieRequest->due_at->copy()->addMinute())) {
            $selfieRequest->update(['status' => SelfieRequest::STATUS_MISSED]);

            return response()->json(['message' => 'Too late — this selfie request has expired.', 'code' => 'selfie_expired'], 422);
        }

        $position = $this->position($request);
        $location = $selfieRequest->attendance->workLocation;

        $selfieRequest->update([
            'taken_at' => now(),
            'photo_path' => $this->selfies->storePhoto($request->file('photo'), $request->user()->id, 'periodic'),
            'latitude' => $position['latitude'],
            'longitude' => $position['longitude'],
            'accuracy' => $position['accuracy'],
            'inside_area' => $location ? $this->geo->isInside($location, $position['latitude'], $position['longitude']) && ! $position['is_mocked'] : null,
            'liveness_passed' => $request->boolean('liveness_passed'),
            'status' => SelfieRequest::STATUS_TAKEN,
        ]);

        $this->faces->scoreLater($request->user()->face_photo_path, $selfieRequest->photo_path,
            fn (float $score) => SelfieRequest::whereKey($selfieRequest->id)->update(['face_match_score' => $score]));

        return response()->json([
            'message' => 'Selfie received. Thank you!',
            'data' => new SelfieRequestResource($selfieRequest),
        ]);
    }
}
