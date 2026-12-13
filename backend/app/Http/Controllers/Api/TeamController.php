<?php

namespace App\Http\Controllers\Api;

use App\Models\AreaExit;
use App\Models\Attendance;
use App\Models\EmployeeRequest;
use App\Models\User;
use App\Services\WorkCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Managers only: who in their departments is in, late, away or absent today. */
class TeamController extends ApiController
{
    public function today(Request $request, WorkCalendar $calendar): JsonResponse
    {
        $viewer = $request->user();
        abort_unless($viewer->isManager(), 403, 'Only department managers can see the team.');

        $today = CarbonImmutable::today();
        $now = CarbonImmutable::now();
        $members = User::employees()->visibleTo($viewer)->whereKeyNot($viewer->id)->where('is_active', true)
            ->with('shift', 'workLocation', 'department', 'shiftAssignments.shift', 'shiftAssignments.workLocation')
            ->orderBy('name')->get();

        $attendances = Attendance::whereIn('user_id', $members->modelKeys())->whereDate('work_date', $today)->get()->keyBy('user_id');
        $outside = AreaExit::whereIn('user_id', $members->modelKeys())->whereNull('returned_at')->pluck('user_id')->flip();

        $rows = $members->map(function (User $u) use ($calendar, $today, $now, $attendances, $outside) {
            $day = $calendar->day($u, $today);
            $a = $attendances->get($u->id);
            $status = match (true) {
                $a && $a->check_out_at !== null => 'left',
                $a && $outside->has($u->id) => 'outside',
                $a !== null => $a->status === 'late' ? 'late' : 'present',
                $day['status'] === WorkCalendar::LEAVE => 'on_leave',
                $day['status'] === WorkCalendar::HOLIDAY => 'holiday',
                $day['status'] === WorkCalendar::DAY_OFF => 'day_off',
                $now->gt($day['shift']->startsAt($today)->addMinutes($day['shift']->grace_minutes)) => 'absent',
                default => 'not_yet',
            };

            return [
                'id' => $u->id,
                'name' => $u->name,
                'job_title' => $u->job_title,
                'department' => $u->department?->name,
                'status' => $status,
                'check_in' => $a?->check_in_at?->format('H:i'),
                'check_out' => $a?->check_out_at?->format('H:i'),
                'late_minutes' => $a?->late_minutes ?? 0,
                'shift' => $day['shift'] ? substr($day['shift']->start_time, 0, 5).'–'.substr($day['shift']->end_time, 0, 5) : null,
            ];
        });

        return response()->json([
            'data' => $rows->values(),
            'counts' => $rows->countBy('status'),
            'pending_requests' => EmployeeRequest::visibleTo($viewer)->where('status', 'pending')->where('user_id', '!=', $viewer->id)->count(),
        ]);
    }
}
