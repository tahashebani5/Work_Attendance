<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AttendanceException;
use App\Services\AttendanceService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The system admin checks an employee in or out in exceptional cases, with a written reason (proposal 5.5). */
class OnBehalfController extends Controller
{
    public function store(Request $request, User $employee, AttendanceService $attendance): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:check_in,check_out'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
            'at' => ['nullable', 'date', 'before_or_equal:now'],
        ]);

        $at = isset($data['at']) ? CarbonImmutable::parse($data['at']) : null;

        try {
            $data['action'] === 'check_in'
                ? $attendance->checkInOnBehalf($employee, $request->user(), $data['reason'], $at)
                : $attendance->checkOutOnBehalf($employee, $request->user(), $data['reason'], $at);
        } catch (AttendanceException $e) {
            $field = match ($e->errorCode) {
                'future_time', 'before_check_in' => 'at',
                'reason_required' => 'reason',
                default => 'action',
            };

            return back()->withInput()->withErrors([$field => __($e->getMessage())]);
        }

        return back()->with('status', $data['action'] === 'check_in'
            ? __(':name was checked in on their behalf.', ['name' => $employee->name])
            : __(':name was checked out on their behalf.', ['name' => $employee->name]));
    }
}
