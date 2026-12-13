<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\User;
use App\Services\WorkCalendar;
use Carbon\CarbonImmutable;
use App\Support\TableExport;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class ReportController extends Controller
{
    public function index(Request $request): View|Response
    {
        $from = $request->input('from', today()->startOfMonth()->toDateString());
        $to = $request->input('to', today()->toDateString());

        $viewer = $request->user();
        $query = Attendance::with(['user', 'workLocation', 'checkInBy', 'checkOutBy', 'offlineSubmissions' => fn ($q) => $q->where('status', 'applied')])->visibleTo($viewer)
            ->withCount([
                'areaExits',
                'selfieRequests as selfies_missed_count' => fn ($q) => $q->where('status', 'missed'),
                'selfieRequests as selfies_taken_count' => fn ($q) => $q->where('status', 'taken'),
            ])
            ->whereBetween('work_date', [$from, $to])
            ->when($request->filled('user_id'), fn ($q) => $q->where('user_id', $request->user_id))
            ->when($request->boolean('missing'), fn ($q) => $q->missingCheckOut())
            ->orderByDesc('work_date')
            ->orderBy('user_id');

        if (in_array($request->input('export'), ['csv', 'xlsx', 'pdf'], true)) {
            return $this->export($request->input('export'), $query->get(), "attendance_{$from}_{$to}", $from, $to);
        }

        $summary = Attendance::query()->visibleTo($viewer)
            ->whereBetween('work_date', [$from, $to])
            ->when($request->filled('user_id'), fn ($q) => $q->where('user_id', $request->user_id))
            ->toBase()
            ->selectRaw('count(*) as days, sum(case when status = ? then 1 else 0 end) as late_days, sum(late_minutes) as late_minutes, sum(worked_minutes) as worked_minutes, sum(outside_minutes) as outside_minutes', ['late'])
            ->first();

        $employee = $request->filled('user_id') ? User::visibleTo($viewer)->with('shift', 'workLocation')->find($request->integer('user_id')) : null;
        $workDays = null;
        if ($employee && $from <= today()->toDateString()) {
            // Shift days, without holidays and approved leave.
            $workDays = app(WorkCalendar::class)
                ->days($employee, CarbonImmutable::parse($from), CarbonImmutable::parse(min($to, today()->toDateString())))
                ->where('status', WorkCalendar::WORK)
                ->count();
        }

        return view('admin.reports.index', [
            'attendances' => $query->paginate(50)->withQueryString(),
            'employee' => $employee,
            'workDays' => $workDays,
            'summary' => $summary,
            'from' => $from,
            'to' => $to,
            'employees' => User::employees()->visibleTo($viewer)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(Request $request, Attendance $attendance): View
    {
        abort_unless(Attendance::visibleTo($request->user())->whereKey($attendance->id)->exists(), 404);
        $attendance->load('user', 'checkInBy', 'checkOutBy', 'workLocation', 'shift', 'areaExits', 'selfieRequests', 'pings', 'events.actor', 'events.supersededBy');

        $sameUser = Attendance::where('user_id', $attendance->user_id);
        $previous = (clone $sameUser)->where('work_date', '<', $attendance->work_date)->orderByDesc('work_date')->first();
        $next = (clone $sameUser)->where('work_date', '>', $attendance->work_date)->orderBy('work_date')->first();

        return view('admin.reports.show', compact('attendance', 'previous', 'next'));
    }

    private function export(string $format, $rows, string $basename, string $from, string $to): Response
    {
        return TableExport::download(
            $format,
            $basename,
            __('Attendance report'),
            array_map('__', ['Date', 'Employee', 'Code', 'Work area', 'Check-in', 'Check-out', 'Status', 'Late min.', 'Hours', 'Overtime h', 'Min. outside', 'Exits', 'Selfies sent', 'Missed selfies', 'Auto check-out', 'Early leave (min)', 'Check-out missing', 'Recorded by']),
            $rows->map(fn ($a) => [
                $a->work_date->toDateString(),
                $a->user?->name,
                $a->user?->employee_code,
                $a->workLocation?->name,
                $a->check_in_at?->format('H:i'),
                $a->check_out_at?->format('H:i'),
                ($a->status === 'late' ? __('Late') : __('On time')).($a->corrected ? ' · '.__('Corrected') : ''),
                $a->late_minutes,
                $a->worked_minutes !== null ? round($a->worked_minutes / 60, 2) : '',
                $a->overtime_minutes ? round($a->overtime_minutes / 60, 2) : '',
                $a->outside_minutes,
                $a->area_exits_count,
                $a->selfies_taken_count,
                $a->selfies_missed_count,
                $a->auto_checked_out ? __('Yes') : __('No'),
                $a->early_leave_minutes,
                $a->check_out_missing ? __('Yes') : __('No'),
                collect([$a->checkInBy?->name, $a->checkOutBy?->name])->filter()->unique()->implode(', '),
            ])->all(),
            $from.' – '.$to,
        );
    }
}
