<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\AreaExitResource;
use App\Http\Resources\AttendanceResource;
use App\Http\Resources\SelfieRequestResource;
use App\Models\AreaExit;
use App\Models\Setting;
use App\Support\ServerClock;
use App\Models\EmployeeRequest;
use App\Models\SelfieRequest;
use App\Services\WorkCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends ApiController
{
    /** Everything the app needs on its home screen, in one call. */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('workLocation', 'shift', 'department');
        $today = CarbonImmutable::today();
        $day = app(WorkCalendar::class)->day($user, $today);
        $shift = $day['shift'];
        $location = $day['location'];
        $policy = $user->effectiveSelfiePolicy();
        $away = EmployeeRequest::outsideAllowed($user, now());

        $attendance = $user->attendances()->with('workLocation')->whereDate('work_date', $today)->first()
            ?? $user->attendances()->with('workLocation')->open()->latest('check_in_at')->first();

        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'employee_code' => $user->employee_code,
                'job_title' => $user->job_title,
                'department' => $user->department?->name,
            ],
            'work_location' => $location ? [
                'id' => $location->id,
                'name' => $location->name,
                'latitude' => $location->latitude,
                'longitude' => $location->longitude,
                'radius_meters' => $location->radius_meters,
                'polygon' => $location->hasPolygon() ? $location->polygon : null,
                'require_wifi' => $location->require_wifi && $location->bssids() !== [],
                'has_kiosk' => $location->kiosk_token !== null,
            ] : null,
            'day' => [
                'status' => $day['status'], // work | holiday | leave | day_off
                'holiday' => $day['holiday'],
                'leave_type' => $day['leave']?->leave_type,
            ],
            // Approved permission / field work in force now: leaving the area raises no alarm.
            'away_allowed' => $away ? ['type' => $away->type, 'until' => $away->end_time ? substr($away->end_time, 0, 5) : null] : null,
            'is_manager' => $user->isManager(),
            'shift' => $shift ? [
                'name' => $shift->name,
                'start_time' => substr($shift->start_time, 0, 5),
                'end_time' => substr($shift->end_time, 0, 5),
                'grace_minutes' => $shift->grace_minutes,
                'works_today' => $shift->worksOn($today),
                'starts_at' => $shift->startsAt($today)->toIso8601String(),
                'ends_at' => $shift->endsAt($today)->toIso8601String(),
                'check_in_opens_at' => $shift->startsAt($today)->subMinutes(config('attendance.early_check_in_minutes'))->toIso8601String(),
            ] : null,
            'today' => $attendance ? new AttendanceResource($attendance) : null,
            'open_exit' => ($exit = $user->areaExits()->where('status', AreaExit::STATUS_OPEN)->latest('exited_at')->first())
                ? new AreaExitResource($exit) : null,
            'pending_selfie' => ($selfie = $user->selfieRequests()->where('status', SelfieRequest::STATUS_PENDING)->where('due_at', '>', now())->latest()->first())
                ? new SelfieRequestResource($selfie) : null,
            'unread_notifications' => $user->appNotifications()->recent()->unread()->count(),
            'settings' => [
                'tracking_enabled' => ! $user->tracking_exempt,
                'selfie_interval_minutes' => $policy?->interval_minutes,
                'ping_interval_minutes' => config('attendance.ping_interval_minutes'),
                'max_gps_accuracy' => config('attendance.max_gps_accuracy'),
                'attendance_mode' => Setting::attendanceMode(),
                'check_in_photo' => $user->checkInPhotoRule(), // null (no photo) | selfie | office
                'offline_check_in' => Setting::offlineAllowed(),
            ],
            'server_time' => now()->toIso8601String(),
            // Signed server time: the app keeps it with its time-since-boot to date offline actions.
            'clock' => ServerClock::stamp($user),
        ]);
    }
}
