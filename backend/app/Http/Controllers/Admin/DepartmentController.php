<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DepartmentController extends Controller
{
    /** List + the add/edit form on the same page (?edit=ID). */
    public function index(Request $request): View
    {
        return view('admin.departments.index', [
            'departments' => Department::with('manager')->withCount('users')->orderBy('name')->get(),
            'department' => ($request->filled('edit') ? Department::find($request->integer('edit')) : null) ?? new Department,
            'employees' => User::employees()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'employee_code']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Department::create($this->validated($request));

        return redirect()->route('admin.departments.index')->with('status', __('Department created.'));
    }

    public function update(Request $request, Department $department): RedirectResponse
    {
        $department->update($this->validated($request, $department));

        return redirect()->route('admin.departments.index')->with('status', __('Department updated.'));
    }

    public function destroy(Department $department): RedirectResponse
    {
        $department->delete();

        return redirect()->route('admin.departments.index')->with('status', __('Department deleted.'));
    }

    private function validated(Request $request, ?Department $department = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:191', Rule::unique('departments')->ignore($department)],
            'manager_id' => ['nullable', Rule::exists('users', 'id')->where('role', User::ROLE_EMPLOYEE)],
        ]);
    }
}
