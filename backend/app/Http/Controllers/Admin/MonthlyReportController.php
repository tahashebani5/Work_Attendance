<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\User;
use App\Services\MonthlySummary;
use App\Support\TableExport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** One row per employee for a month: days present, late, absent, leave, hours and overtime. */
class MonthlyReportController extends Controller
{
    public function __construct(private MonthlySummary $summary) {}

    public function index(Request $request): View|Response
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

        $rows = $employees->map(fn (User $u) => ['user' => $u] + $this->summary->forUser($u, $month));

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

        return view('admin.reports.monthly', [
            'rows' => $rows,
            'month' => $month,
            'departments' => $viewer->isAdmin() ? Department::orderBy('name')->get() : $viewer->managedDepartments()->orderBy('name')->get(),
        ]);
    }
}
