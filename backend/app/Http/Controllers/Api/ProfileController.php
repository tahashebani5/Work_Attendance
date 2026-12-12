<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\AreaExitResource;
use App\Http\Resources\AttendanceResource;
use App\Http\Resources\SelfieRequestResource;
use App\Models\AreaExit;
use App\Models\SelfieRequest;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends ApiController
{
    /** Everything the app needs on its home screen, in one call. */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('workLocation', 'shift');
        $today = CarbonImmutable::today();
        $shift = $user->shift;
        $policy = $user->effectiveSelfiePolicy();

        $attendance = $user->attendances()->with('workLocation')->whereDate('work_date', $today)->first()
            ?? $user->attendances()->with('workLocation')->open()->latest('check_in_at')->first();

        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'employee_code' => $user->employee_code,
                'job_title' => $user->job_title,
                'department' => $user->department,
            ],
            'work_location' => $user->workLocation ? [
                'id' => $user->workLocation->id,
                'name' => $user->workLocation->name,
                'latitude' => $user->workLocation->latitude,
                'longitude' => $user->workLocation->longitude,
                'radius_meters' => $user->workLocation->radius_meters,
            ] : null,
            'shift' => $shift ? [
                'name' => $shift->name,
                'start_time' => substr($shift->start_time, 0, 5),
                'end_time' => substr($shift->end_time, 0, 5),
                'grace_minutes' => $shift->grace_minutes,
                'works_today' => $shift->worksOn($today),
                'starts_at' => $shift->startsAt($today)->toIso8601String(),
                'ends_at' => $shift->endsAt($today)->toIso8601String(),
            ] : null,
            'today' => $attendance ? new AttendanceResource($attendance) : null,
            'open_exit' => ($exit = $user->areaExits()->where('status', AreaExit::STATUS_OPEN)->latest('exited_at')->first())
                ? new AreaExitResource($exit) : null,
            'pending_selfie' => ($selfie = $user->selfieRequests()->where('status', SelfieRequest::STATUS_PENDING)->where('due_at', '>', now())->latest()->first())
                ? new SelfieRequestResource($selfie) : null,
            'settings' => [
                'tracking_enabled' => ! $user->tracking_exempt,
                'selfie_interval_minutes' => $policy?->interval_minutes,
                'ping_interval_minutes' => config('attendance.ping_interval_minutes'),
                'max_gps_accuracy' => config('attendance.max_gps_accuracy'),
            ],
            'server_time' => now()->toIso8601String(),
        ]);
    }
}
