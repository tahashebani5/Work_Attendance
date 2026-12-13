<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ShiftAssignment;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Dated shifts (rotation) for one employee, managed from the employee page. */
class ShiftAssignmentController extends Controller
{
    public function store(Request $request, User $employee): RedirectResponse
    {
        $data = $request->validate([
            'shift_id' => ['required', 'exists:shifts,id'],
            'work_location_id' => ['nullable', 'exists:work_locations,id'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'note' => ['nullable', 'string', 'max:191'],
        ]);

        $employee->shiftAssignments()->create($data);

        return redirect()->route('admin.employees.edit', $employee)->with('status', __('Shift schedule added.'))->withFragment('schedule');
    }

    public function destroy(ShiftAssignment $assignment): RedirectResponse
    {
        $employee = $assignment->user;
        $assignment->delete();

        return redirect()->route('admin.employees.edit', $employee)->with('status', __('Shift schedule removed.'))->withFragment('schedule');
    }
}
