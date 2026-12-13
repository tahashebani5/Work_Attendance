<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AreaExit;
use App\Models\Attendance;
use App\Models\Device;
use App\Models\EmployeeRequest;
use App\Models\Holiday;
use App\Models\OfflineSubmission;
use App\Models\SelfieRequest;
use App\Models\User;
use App\Models\WorkLocation;
use App\Services\WorkCalendar;
use App\Support\EmployeeRequestLabels;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(private WorkCalendar $calendar) {}

    public function __invoke(Request $request): View
    {
        $today = today();
        $viewer = $request->user();
        $holidays = Holiday::datesBetween($today, $today);
        $leaves = EmployeeRequest::approved()->where('type', EmployeeRequest::TYPE_LEAVE)->covering($today)->get()->groupBy('user_id');
        $locations = WorkLocation::where('is_active', true)->orderBy('name')->get();
        $areaId = $request->integer('area') ?: null;

        $employees = User::employees()->where('is_active', true)->visibleTo($viewer)
            ->when($areaId, fn ($q) => $q->where('work_location_id', $areaId))
            ->with(['shift', 'workLocation', 'shiftAssignments.shift', 'shiftAssignments.workLocation', 'attendances' => fn ($q) => $q->whereDate('work_date', $today)])
            ->orderBy('name')
            ->get();

        $ongoingExits = AreaExit::ongoing()->visibleTo($viewer)->with('user')->get()->keyBy('user_id');

        $rows = $employees->map(fn (User $user) => $this->row($user, $ongoingExits->get($user->id), $holidays, $leaves->get($user->id, collect())));

        $scheduled = $rows->filter(fn ($r) => $r['scheduled'])->count();
        $present = $rows->whereIn('state', ['inside', 'outside', 'signal_lost', 'checked_out'])->count();
        $late = $rows->filter(fn ($r) => $r['attendance']?->status === 'late');
        $outside = $rows->where('state', 'outside');

        return view('admin.dashboard', [
            'rows' => $rows,
            'locations' => $locations,
            'areaId' => $areaId,
            'counts' => [
                'all' => $rows->count(),
                'inside' => $rows->where('state', 'inside')->count(),
                'outside' => $outside->count(),
                'late' => $late->count(),
                'absent' => $rows->where('state', 'absent')->count(),
                'checked_out' => $rows->where('state', 'checked_out')->count(),
                'away' => $rows->whereIn('state', ['on_leave', 'holiday'])->count(),
            ],
            'stats' => [
                'present' => $present,
                'scheduled' => max($scheduled, $present),
                'late' => $late->count(),
                'avg_late' => $late->count() ? (int) round($late->avg(fn ($r) => $r['attendance']->late_minutes)) : 0,
                'absent' => $rows->where('state', 'absent')->count(),
                'outside' => $outside->count(),
                'outside_long' => $outside->filter(fn ($r) => $r['exit']->minutesOutside() >= config('attendance.exit_escalate_minutes'))->count(),
                'pending_reviews' => AreaExit::visibleTo($viewer)->where('status', AreaExit::STATUS_PENDING_REVIEW)->count(),
                'pending_requests' => EmployeeRequest::visibleTo($viewer)->where('status', EmployeeRequest::STATUS_PENDING)->count(),
                'missed_selfies' => SelfieRequest::visibleTo($viewer)->whereDate('requested_at', $today)->where('status', 'missed')->count(),
                'pending_devices' => $viewer->isAdmin() ? Device::where('is_approved', false)->count() : 0,
                'missing_check_outs' => Attendance::visibleTo($viewer)->missingCheckOut()->count(),
                'offline_pending' => $viewer->isAdmin() ? OfflineSubmission::pending()->count() : 0,
                'on_leave' => $rows->where('state', 'on_leave')->count(),
            ],
            'holiday' => $holidays->first(),
            'escalated' => AreaExit::ongoing()->visibleTo($viewer)->whereNotNull('escalated_at')->with('user')->get(),
            'map' => $this->mapData($areaId, $locations, $viewer),
            'activity' => $this->activity($today, $viewer),
        ]);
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

        // Groups used by the filter buttons above the table.
        $groups = [$state];
        if (in_array($state, ['holiday', 'on_leave'], true)) {
            $groups[] = 'away';
        }
        if ($attendance?->status === 'late') {
            $groups[] = 'late';
        }

        return compact('user', 'attendance', 'exit', 'state', 'scheduled', 'groups', 'shift');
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
                'lat' => $ping?->latitude ?? $a->check_in_lat,
                'lng' => $ping?->longitude ?? $a->check_in_lng,
                'state' => $a->signal_lost_at ? 'nosignal' : ($ongoing->has($a->user_id) ? 'outside' : 'inside'),
                'minutes' => $ongoing->has($a->user_id) ? (int) $ongoing[$a->user_id]->diffInMinutes(now()) : null,
            ];
        })->values();

        return [
            'area' => ['name' => $area->name, 'lat' => $area->latitude, 'lng' => $area->longitude, 'r' => $area->radius_meters, 'polygon' => $area->hasPolygon() ? $area->polygon : null],
            'points' => $points,
            'counts' => $points->countBy('state'),
            'employees' => User::employees()->visibleTo($viewer)->where('is_active', true)->where('work_location_id', $area->id)->count(),
        ];
    }

    /** Today's latest events, newest first. */
    private function activity($today, User $viewer): Collection
    {
        $events = collect();

        AreaExit::with('user')->visibleTo($viewer)->whereDate('exited_at', $today)->latest('exited_at')->limit(10)->get()->each(function (AreaExit $x) use ($events) {
            $events->push(['at' => $x->exited_at, 'name' => $x->user->name, 'text' => $x->reason ? __('left the area · reason sent') : __('left the area · no reason yet'), 'pill' => null]);
            if ($x->returned_at) {
                $events->push(['at' => $x->returned_at, 'name' => $x->user->name, 'text' => __('came back to the area after :n min', ['n' => $x->duration_minutes]), 'pill' => null]);
            }
        });

        SelfieRequest::with('user')->visibleTo($viewer)->whereDate('requested_at', $today)->where('status', 'missed')->latest('due_at')->limit(5)->get()
            ->each(fn (SelfieRequest $s) => $events->push(['at' => $s->due_at, 'name' => $s->user->name, 'text' => __('missed a selfie request'), 'pill' => ['r', __('Missed')]]));

        Attendance::with('user')->visibleTo($viewer)->whereDate('work_date', $today)->where('status', 'late')->latest('check_in_at')->limit(5)->get()
            ->each(fn (Attendance $a) => $events->push(['at' => $a->check_in_at, 'name' => $a->user->name, 'text' => __('checked in late'), 'pill' => ['o', __('Late :n m', ['n' => $a->late_minutes])]]));

        EmployeeRequest::with('user')->visibleTo($viewer)->where('status', EmployeeRequest::STATUS_PENDING)->latest()->limit(5)->get()
            ->each(fn (EmployeeRequest $r) => $events->push(['at' => $r->created_at, 'name' => $r->user->name, 'text' => __('sent a request: :type', ['type' => __(EmployeeRequestLabels::type($r))]), 'pill' => ['o', __('Pending')]]));

        Device::with('user')->where('is_approved', false)->when(! $viewer->isAdmin(), fn ($q) => $q->whereRaw('1 = 0'))->latest()->limit(3)->get()
            ->each(fn (Device $d) => $events->push(['at' => $d->created_at, 'name' => __('New phone'), 'text' => __('waiting for approval · :who, :model', ['who' => $d->user->name, 'model' => $d->model ?? $d->platform]), 'pill' => null]));

        return $events->sortByDesc('at')->take(8)->values();
    }
}
