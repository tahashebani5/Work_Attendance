<?php

namespace App\Services;

use App\Models\AreaExit;
use App\Models\Attendance;
use App\Models\Device;
use App\Models\EmployeeRequest;
use App\Models\Holiday;
use App\Models\OfflineSubmission;
use App\Models\SelfieRequest;
use App\Models\User;
use App\Models\WorkLocation;
use App\Support\AdminPresenter as P;
use Illuminate\Support\Collection;

/**
 * Today's picture for the admin dashboard home page: who is in, late, outside or absent,
 * the live map, the arrivals timeline and the latest events. Managers only see their own departments.
 */
class AdminOverview
{
    public function __construct(private WorkCalendar $calendar) {}

    public function build(User $viewer, ?int $areaId = null): array
    {
        $today = today();
        $holidays = Holiday::datesBetween($today, $today);
        $leaves = EmployeeRequest::approved()->where('type', EmployeeRequest::TYPE_LEAVE)->covering($today)->get()->groupBy('user_id');
        $locations = WorkLocation::where('is_active', true)->orderBy('name')->get();

        $employees = User::employees()->where('is_active', true)->visibleTo($viewer)
            ->when($areaId, fn ($q) => $q->where('work_location_id', $areaId))
            ->with(['shift', 'workLocation', 'department', 'shiftAssignments.shift', 'shiftAssignments.workLocation', 'attendances' => fn ($q) => $q->whereDate('work_date', $today)])
            ->orderBy('name')
            ->get();

        $ongoingExits = AreaExit::ongoing()->visibleTo($viewer)->get()->keyBy('user_id');

        $rows = $employees->map(fn (User $user) => $this->row($user, $ongoingExits->get($user->id), $holidays, $leaves->get($user->id, collect())));

        $scheduled = $rows->where('scheduled', true)->count();
        $present = $rows->whereIn('state', ['inside', 'outside', 'signal_lost', 'checked_out'])->count();
        $late = $rows->where('late', true);
        $outside = $rows->where('state', 'outside');

        return [
            'date' => $today->toDateString(),
            'now' => P::time(now()),
            'holiday' => $holidays->first(),
            'area_id' => $areaId,
            'locations' => $locations->map(fn ($l) => ['id' => $l->id, 'name' => $l->name])->values(),
            'counts' => [
                'all' => $rows->count(),
                'inside' => $rows->where('state', 'inside')->count(),
                'outside' => $outside->count(),
                'signal_lost' => $rows->where('state', 'signal_lost')->count(),
                'late' => $late->count(),
                'absent' => $rows->where('state', 'absent')->count(),
                'not_yet' => $rows->where('state', 'not_yet')->count(),
                'checked_out' => $rows->where('state', 'checked_out')->count(),
                'on_leave' => $rows->where('state', 'on_leave')->count(),
                'holiday' => $rows->where('state', 'holiday')->count(),
                'day_off' => $rows->where('state', 'day_off')->count(),
            ],
            'stats' => [
                'present' => $present,
                'scheduled' => max($scheduled, $present),
                'attendance_rate' => max($scheduled, $present) ? (int) round($present / max($scheduled, $present) * 100) : null,
                'late' => $late->count(),
                'avg_late' => $late->count() ? (int) round($late->avg('late_minutes')) : 0,
                'absent' => $rows->where('state', 'absent')->count(),
                'outside' => $outside->count(),
                'outside_long' => $outside->filter(fn ($r) => $r['exit_minutes'] >= config('attendance.exit_escalate_minutes'))->count(),
                'pending_reviews' => AreaExit::visibleTo($viewer)->where('status', AreaExit::STATUS_PENDING_REVIEW)->count(),
                'pending_requests' => EmployeeRequest::visibleTo($viewer)->where('status', EmployeeRequest::STATUS_PENDING)->count(),
                'missed_selfies' => SelfieRequest::visibleTo($viewer)->whereDate('requested_at', $today)->where('status', 'missed')->count(),
                'pending_devices' => $viewer->isAdmin() ? Device::where('is_approved', false)->count() : 0,
                'missing_check_outs' => Attendance::visibleTo($viewer)->missingCheckOut()->count(),
                'offline_pending' => $viewer->isAdmin() ? OfflineSubmission::pending()->count() : 0,
            ],
            'rows' => $rows->values(),
            'escalated' => AreaExit::ongoing()->visibleTo($viewer)->whereNotNull('escalated_at')->with('user')->get()->map(fn ($x) => P::areaExit($x))->values(),
            'map' => $this->mapData($areaId, $locations, $viewer),
            'arrivals' => $this->arrivals($rows),
            'shift' => $this->mainShift($rows),
            'activity' => $this->activity($today, $viewer),
        ];
    }

    private function row(User $user, ?AreaExit $exit, Collection $holidays, Collection $leaves): array
    {
        $today = today();
        $attendance = $user->attendances->first();
        $day = $this->calendar->day($user, $today, $holidays, $leaves);
        $shift = $day['shift'];
        $scheduled = $day['status'] === WorkCalendar::WORK;

        $state = match (true) {
            $attendance && ($attendance->check_out_at !== null || $attendance->check_out_missing) => 'checked_out',
            $attendance && $exit !== null => 'outside',
            $attendance && $attendance->signal_lost_at !== null => 'signal_lost',
            (bool) $attendance => 'inside',
            $day['status'] === WorkCalendar::HOLIDAY => 'holiday',
            $day['status'] === WorkCalendar::LEAVE => 'on_leave',
            ! $scheduled => 'day_off',
            $shift && now()->gt($shift->startsAt($today)->addMinutes($shift->grace_minutes)) => 'absent',
            default => 'not_yet',
        };

        return [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'employee_code' => $user->employee_code,
                'job_title' => $user->job_title,
                'department' => $user->department?->name,
            ],
            'state' => $state,
            'scheduled' => $scheduled,
            'late' => $attendance?->status === 'late',
            'late_minutes' => (int) ($attendance?->late_minutes ?? 0),
            'shift' => $shift ? ['name' => $shift->name, 'start' => substr($shift->start_time, 0, 5), 'end' => substr($shift->end_time, 0, 5)] : null,
            'location' => $day['location']?->name,
            'attendance_id' => $attendance?->id,
            'check_in_at' => P::time($attendance?->check_in_at),
            'check_out_at' => P::time($attendance?->check_out_at),
            'check_in_method' => $attendance?->check_in_method,
            'worked_minutes' => $attendance?->worked_minutes,
            'exit_minutes' => $exit ? $exit->minutesOutside() : 0,
            'exit_reason' => $exit?->reason,
        ];
    }

    /** Check-in times of today (for the arrivals chart). */
    private function arrivals(Collection $rows): array
    {
        return $rows->filter(fn ($r) => $r['check_in_at'])
            ->map(fn ($r) => ['name' => $r['user']['name'], 'at' => $r['check_in_at'], 'late' => $r['late']])
            ->sortBy('at')->values()->all();
    }

    /** The shift most people work today (start, end and the end of the grace period). */
    private function mainShift(Collection $rows): ?array
    {
        $users = User::with('shift')->whereIn('id', $rows->where('scheduled', true)->pluck('user.id'))->get();
        $shift = $users->pluck('shift')->filter()->countBy('id')->sortDesc()->keys()->first();
        $shift = $shift ? $users->pluck('shift')->filter()->firstWhere('id', $shift) : null;

        return $shift ? [
            'name' => $shift->name,
            'start' => substr($shift->start_time, 0, 5),
            'end' => substr($shift->end_time, 0, 5),
            'grace_until' => $shift->startsAt(today())->addMinutes($shift->grace_minutes)->format('H:i'),
        ] : null;
    }

    /** Latest position of everyone checked in, for one work area. */
    private function mapData(?int $areaId, Collection $locations, User $viewer): ?array
    {
        $open = Attendance::open()->visibleTo($viewer)->whereDate('work_date', today())
            ->when($areaId, fn ($q) => $q->where('work_location_id', $areaId))
            ->with(['user:id,name', 'pings' => fn ($q) => $q->latest('recorded_at')->limit(1)])
            ->get();

        $area = $areaId
            ? $locations->firstWhere('id', $areaId)
            : $locations->firstWhere('id', $open->countBy('work_location_id')->sortDesc()->keys()->first()) ?? $locations->first();

        if (! $area) {
            return null;
        }

        $ongoing = AreaExit::ongoing()->visibleTo($viewer)->pluck('exited_at', 'user_id');

        $points = $open->where('work_location_id', $area->id)->map(function (Attendance $a) use ($ongoing) {
            $ping = $a->pings->first();

            return [
                'name' => $a->user?->name,
                'lat' => (float) ($ping?->latitude ?? $a->check_in_lat),
                'lng' => (float) ($ping?->longitude ?? $a->check_in_lng),
                'state' => $a->signal_lost_at ? 'nosignal' : ($ongoing->has($a->user_id) ? 'outside' : 'inside'),
                'minutes' => $ongoing->has($a->user_id) ? (int) $ongoing[$a->user_id]->diffInMinutes(now()) : null,
            ];
        })->values();

        return [
            'area' => ['id' => $area->id, 'name' => $area->name, 'lat' => (float) $area->latitude, 'lng' => (float) $area->longitude, 'radius' => (int) $area->radius_meters, 'polygon' => $area->hasPolygon() ? $area->polygon : null],
            'points' => $points,
            'counts' => $points->countBy('state'),
            'employees' => User::employees()->visibleTo($viewer)->where('is_active', true)->where('work_location_id', $area->id)->count(),
        ];
    }

    /** Today's latest events, newest first. Each event has a type the dashboard turns into words. */
    private function activity($today, User $viewer): array
    {
        $events = collect();

        AreaExit::with('user')->visibleTo($viewer)->whereDate('exited_at', $today)->latest('exited_at')->limit(10)->get()->each(function (AreaExit $x) use ($events) {
            $events->push(['at' => $x->exited_at, 'name' => $x->user->name, 'type' => $x->reason ? 'exit_with_reason' : 'exit_no_reason', 'value' => null]);
            if ($x->returned_at) {
                $events->push(['at' => $x->returned_at, 'name' => $x->user->name, 'type' => 'returned', 'value' => $x->duration_minutes]);
            }
        });

        SelfieRequest::with('user')->visibleTo($viewer)->whereDate('requested_at', $today)->where('status', 'missed')->latest('due_at')->limit(5)->get()
            ->each(fn (SelfieRequest $s) => $events->push(['at' => $s->due_at, 'name' => $s->user->name, 'type' => 'selfie_missed', 'value' => null]));

        Attendance::with('user')->visibleTo($viewer)->whereDate('work_date', $today)->latest('check_in_at')->limit(8)->get()
            ->each(fn (Attendance $a) => $events->push(['at' => $a->check_in_at, 'name' => $a->user->name, 'type' => $a->status === 'late' ? 'late_check_in' : 'check_in', 'value' => $a->late_minutes]));

        EmployeeRequest::with('user')->visibleTo($viewer)->where('status', EmployeeRequest::STATUS_PENDING)->latest()->limit(5)->get()
            ->each(fn (EmployeeRequest $r) => $events->push(['at' => $r->created_at, 'name' => $r->user->name, 'type' => 'request', 'value' => $r->type === EmployeeRequest::TYPE_LEAVE ? 'leave_'.$r->leave_type : $r->type]));

        if ($viewer->isAdmin()) {
            Device::with('user')->where('is_approved', false)->latest()->limit(3)->get()
                ->each(fn (Device $d) => $events->push(['at' => $d->created_at, 'name' => $d->user->name, 'type' => 'new_device', 'value' => $d->model ?? $d->platform]));
        }

        return $events->sortByDesc('at')->take(10)->map(fn ($e) => ['at' => P::time($e['at'])] + $e)->values()->all();
    }
}
