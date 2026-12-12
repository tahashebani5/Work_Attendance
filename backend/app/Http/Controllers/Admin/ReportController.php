<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\User;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(Request $request): View|StreamedResponse
    {
        $from = $request->input('from', today()->startOfMonth()->toDateString());
        $to = $request->input('to', today()->toDateString());

        $query = Attendance::with('user', 'workLocation')
            ->withCount([
                'areaExits',
                'selfieRequests as selfies_missed_count' => fn ($q) => $q->where('status', 'missed'),
                'selfieRequests as selfies_taken_count' => fn ($q) => $q->where('status', 'taken'),
            ])
            ->whereBetween('work_date', [$from, $to])
            ->when($request->filled('user_id'), fn ($q) => $q->where('user_id', $request->user_id))
            ->orderByDesc('work_date')
            ->orderBy('user_id');

        if ($request->input('export') === 'csv') {
            return $this->csv($query->get(), "attendance_{$from}_{$to}.csv");
        }

        $summary = Attendance::query()
            ->whereBetween('work_date', [$from, $to])
            ->when($request->filled('user_id'), fn ($q) => $q->where('user_id', $request->user_id))
            ->toBase()
            ->selectRaw('count(*) as days, sum(case when status = ? then 1 else 0 end) as late_days, sum(late_minutes) as late_minutes, sum(worked_minutes) as worked_minutes, sum(outside_minutes) as outside_minutes', ['late'])
            ->first();

        $employee = $request->filled('user_id') ? User::with('shift', 'workLocation')->find($request->integer('user_id')) : null;
        $workDays = null;
        if ($employee?->shift) {
            $workDays = 0;
            foreach (CarbonPeriod::create($from, min($to, today()->toDateString())) as $day) {
                $workDays += $employee->shift->worksOn($day) ? 1 : 0;
            }
        }

        return view('admin.reports.index', [
            'attendances' => $query->paginate(50)->withQueryString(),
            'employee' => $employee,
            'workDays' => $workDays,
            'summary' => $summary,
            'from' => $from,
            'to' => $to,
            'employees' => User::employees()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(Attendance $attendance): View
    {
        $attendance->load('user', 'workLocation', 'shift', 'areaExits', 'selfieRequests', 'pings');

        $sameUser = Attendance::where('user_id', $attendance->user_id);
        $previous = (clone $sameUser)->where('work_date', '<', $attendance->work_date)->orderByDesc('work_date')->first();
        $next = (clone $sameUser)->where('work_date', '>', $attendance->work_date)->orderBy('work_date')->first();

        return view('admin.reports.show', compact('attendance', 'previous', 'next'));
    }

    private function csv($rows, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows Arabic names correctly
            fputcsv($out, array_map('__', ['Date', 'Employee', 'Code', 'Work area', 'Check-in', 'Check-out', 'Status', 'Late min.', 'Hours', 'Min. outside', 'Exits', 'Selfies sent', 'Missed selfies', 'Auto check-out']));

            foreach ($rows as $a) {
                fputcsv($out, [
                    $a->work_date->toDateString(),
                    $a->user?->name,
                    $a->user?->employee_code,
                    $a->workLocation?->name,
                    $a->check_in_at?->format('H:i'),
                    $a->check_out_at?->format('H:i'),
                    $a->status === 'late' ? __('Late') : __('On time'),
                    $a->late_minutes,
                    $a->worked_minutes !== null ? round($a->worked_minutes / 60, 2) : '',
                    $a->outside_minutes,
                    $a->area_exits_count,
                    $a->selfies_taken_count,
                    $a->selfies_missed_count,
                    $a->auto_checked_out ? __('Yes') : __('No'),
                ]);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
