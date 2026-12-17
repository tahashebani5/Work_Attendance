<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Department;
use App\Models\User;
use App\Services\MonthlySummary;
use App\Services\WorkCalendar;
use App\Support\AdminPresenter as P;
use App\Support\TableExport;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * @tags Admin · Reports
 */
class ReportController extends Controller
{
    /** Attendance records between two dates. Add export=csv|xlsx|pdf to download the table. */
    public function attendance(Request $request): JsonResponse|Response
    {
        $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'export' => ['nullable', 'in:csv,xlsx,pdf'],
        ]);

        $from = $request->input('from', today()->startOfMonth()->toDateString());
        $to = $request->input('to', today()->toDateString());
        $viewer = $request->user();

        $query = Attendance::with(['user', 'workLocation', 'checkInBy', 'checkOutBy'])->visibleTo($viewer)
            ->withCount([
                'areaExits',
                'selfieRequests as selfies_missed_count' => fn ($q) => $q->where('status', 'missed'),
                'selfieRequests as selfies_taken_count' => fn ($q) => $q->where('status', 'taken'),
            ])
            ->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)
            ->when($request->filled('user_id'), fn ($q) => $q->where('user_id', $request->integer('user_id')))
            ->when($request->boolean('missing'), fn ($q) => $q->missingCheckOut())
            ->when($request->input('status') === 'late', fn ($q) => $q->where('status', 'late'))
            ->orderByDesc('work_date')
            ->orderBy('user_id');

        if ($request->filled('export')) {
            return $this->export($request->input('export'), $query->get(), "attendance_{$from}_{$to}", $from, $to);
        }

        $summary = Attendance::query()->visibleTo($viewer)
            ->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)
            ->when($request->filled('user_id'), fn ($q) => $q->where('user_id', $request->integer('user_id')))
            ->toBase()
            ->selectRaw('count(*) as days, sum(case when status = ? then 1 else 0 end) as late_days, sum(late_minutes) as late_minutes, sum(worked_minutes) as worked_minutes, sum(outside_minutes) as outside_minutes, sum(overtime_minutes) as overtime_minutes', ['late'])
            ->first();

        $employee = $request->filled('user_id') ? User::visibleTo($viewer)->find($request->integer('user_id')) : null;
        $workDays = null;
        if ($employee && $from <= today()->toDateString()) {
            // Shift days, without holidays and approved leave.
            $workDays = app(WorkCalendar::class)
                ->days($employee, CarbonImmutable::parse($from), CarbonImmutable::parse(min($to, today()->toDateString())))
                ->where('status', WorkCalendar::WORK)
                ->count();
        }

        return response()->json(P::page($query->paginate(50), fn (Attendance $a) => P::attendance($a)) + [
            'from' => $from,
            'to' => $to,
            'employee' => P::userBrief($employee),
            'work_days' => $workDays,
            'summary' => [
                'days' => (int) ($summary->days ?? 0),
                'late_days' => (int) ($summary->late_days ?? 0),
                'late_minutes' => (int) ($summary->late_minutes ?? 0),
                'worked_minutes' => (int) ($summary->worked_minutes ?? 0),
                'outside_minutes' => (int) ($summary->outside_minutes ?? 0),
                'overtime_minutes' => (int) ($summary->overtime_minutes ?? 0),
            ],
        ]);
    }

    /** One day of one employee: times, photos, exits, selfies, location trail and the event history. */
    public function show(Request $request, Attendance $attendance): JsonResponse
    {
        abort_unless(Attendance::visibleTo($request->user())->whereKey($attendance->id)->exists(), 404);
        $attendance->load('user', 'checkInBy', 'checkOutBy', 'workLocation', 'shift', 'areaExits', 'selfieRequests', 'pings', 'events.actor', 'events.supersededBy');

        $sameUser = Attendance::where('user_id', $attendance->user_id);

        return response()->json([
            'data' => P::attendance($attendance, full: true),
            'previous_id' => (clone $sameUser)->where('work_date', '<', $attendance->work_date)->orderByDesc('work_date')->value('id'),
            'next_id' => (clone $sameUser)->where('work_date', '>', $attendance->work_date)->orderBy('work_date')->value('id'),
        ]);
    }

    /** Monthly totals per employee. Add export=csv|xlsx|pdf to download. */
    public function monthly(Request $request, MonthlySummary $summary): JsonResponse|Response
    {
        $viewer = $request->user();
        $month = $request->filled('month') && preg_match('/^\d{4}-\d{2}$/', $request->input('month'))
            ? CarbonImmutable::createFromFormat('Y-m-d', $request->input('month').'-01')->startOfMonth()
            : CarbonImmutable::now()->startOfMonth();

        $employees = User::employees()->visibleTo($viewer)->where('is_active', true)
            ->when($request->filled('department'), fn ($q) => $q->where('department_id', $request->integer('department')))
            ->with('department')
            ->orderBy('name')
            ->get();

        $rows = $employees->map(fn (User $u) => ['user' => $u] + $summary->forUser($u, $month));

        if (in_array($request->input('export'), ['csv', 'xlsx', 'pdf'], true)) {
            $hours = fn (int $m) => round($m / 60, 1);

            return TableExport::download(
                $request->input('export'),
                'monthly_'.$month->format('Y-m'),
                __('Monthly attendance · :month', ['month' => $month->translatedFormat('F Y')]),
                array_map('__', ['Employee', 'Code', 'Department', 'Work days', 'Present', 'Late days', 'Late min.', 'Absent', 'Leave days', 'Holidays', 'Hours', 'Overtime h', 'Early leave (min)', 'Check-outs not recorded', 'Min. outside', 'Missed selfies', 'Attendance %']),
                $rows->map(fn ($r) => [
                    $r['user']->name, $r['user']->employee_code, $r['user']->department?->name,
                    $r['totals']['scheduled'], $r['totals']['present'], $r['totals']['late_days'], $r['totals']['late_minutes'],
                    $r['totals']['absent'], $r['totals']['leave_days'], $r['totals']['holidays'],
                    $hours($r['totals']['worked_minutes']), $hours($r['totals']['overtime_minutes']),
                    $r['totals']['early_leave_minutes'], $r['totals']['missing_check_outs'],
                    $r['totals']['outside_minutes'], $r['totals']['selfies_missed'], $r['totals']['attendance_rate'],
                ])->all(),
                $request->filled('department') ? Department::find($request->integer('department'))?->name : null,
            );
        }

        return response()->json([
            'month' => $month->format('Y-m'),
            'data' => $rows->map(fn ($r) => [
                'user' => P::userBrief($r['user']) + ['department' => $r['user']->department?->name],
                'totals' => $r['totals'],
                'days' => $request->boolean('with_days') ? $r['days'] : null,
            ])->values(),
        ]);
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
