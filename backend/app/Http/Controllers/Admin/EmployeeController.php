<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Device;
use App\Models\SelfiePolicy;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkLocation;
use App\Services\SelfieService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EmployeeController extends Controller
{
    public function index(Request $request): View
    {
        $perPage = in_array($request->integer('per_page'), [25, 50, 100], true) ? $request->integer('per_page') : 25;

        $viewer = $request->user();
        $employees = User::employees()->visibleTo($viewer)
            ->with('workLocation', 'shift', 'selfiePolicy', 'devices', 'department')
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', '%'.$request->q.'%')
                ->orWhere('employee_code', 'like', '%'.$request->q.'%')
                ->orWhere('email', 'like', '%'.$request->q.'%')))
            ->when($request->filled('area'), fn ($q) => $q->where('work_location_id', $request->integer('area')))
            ->when($request->filled('shift'), fn ($q) => $q->where('shift_id', $request->integer('shift')))
            ->when($request->filled('department'), fn ($q) => $q->where('department_id', $request->integer('department')))
            ->when($request->input('status') === 'active', fn ($q) => $q->where('is_active', true))
            ->when($request->input('status') === 'disabled', fn ($q) => $q->where('is_active', false))
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString();

        $total = User::employees()->visibleTo($viewer)->count();

        return view('admin.employees.index', [
            'employees' => $employees,
            'total' => $total,
            'active' => User::employees()->visibleTo($viewer)->where('is_active', true)->count(),
            'pendingDevices' => $viewer->isAdmin() ? Device::with('user')->where('is_approved', false)->latest()->get() : collect(),
            'locations' => WorkLocation::orderBy('name')->get(),
            'shifts' => Shift::orderBy('name')->get(),
            'hasLocation' => WorkLocation::exists(),
            'hasShift' => Shift::exists(),
            'perPage' => $perPage,
        ]);
    }

    public function create(): View
    {
        return view('admin.employees.form', $this->formData(new User(['is_active' => true])));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['role'] = User::ROLE_EMPLOYEE;
        $user = User::create(Arr::except($data, 'face_photo'));
        $this->saveFacePhoto($request, $user);

        return redirect()->route('admin.employees.index')->with('status', __('Employee created.'));
    }

    public function edit(User $employee): View
    {
        return view('admin.employees.form', $this->formData($employee->load('devices', 'shiftAssignments.shift', 'shiftAssignments.workLocation')));
    }

    public function update(Request $request, User $employee): RedirectResponse
    {
        $data = $this->validated($request, $employee);

        if (empty($data['password'])) {
            unset($data['password']);
        }

        $employee->update(Arr::except($data, 'face_photo'));
        $this->saveFacePhoto($request, $employee);

        return redirect()->route('admin.employees.index')->with('status', __('Employee updated.'));
    }

    public function approveDevice(Device $device): RedirectResponse
    {
        $device->update(['is_approved' => true, 'approved_at' => now()]);
        AuditLog::record('approved', $device, [], $device->user->name.' · '.($device->model ?? $device->device_uid));

        return back()->with('status', __('Phone approved.'));
    }

    /** Removes a phone; the employee will have to log in again (and the next phone needs approval). */
    public function removeDevice(Device $device): RedirectResponse
    {
        $device->user->tokens()->where('name', $device->device_uid)->delete();
        AuditLog::record('removed', $device, [], $device->user->name.' · '.($device->model ?? $device->device_uid));
        $device->deleteQuietly();

        return back()->with('status', __('Phone removed.'));
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'email' => ['required', 'email', Rule::unique('users')->ignore($user)],
            'employee_code' => ['nullable', 'string', 'max:50', Rule::unique('users')->ignore($user)],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:6'],
            'phone' => ['nullable', 'string', 'max:50'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'annual_leave_days' => ['required', 'integer', 'min:0', 'max:365'],
            'face_photo' => ['nullable', 'image', 'max:5120'],
            'job_title' => ['nullable', 'string', 'max:191'],
            'work_location_id' => ['nullable', 'exists:work_locations,id'],
            'shift_id' => ['nullable', 'exists:shifts,id'],
            'selfie_policy_id' => ['nullable', 'exists:selfie_policies,id'],
            'check_in_photo' => ['nullable', 'in:required,off'],
            'check_in_photo_kind' => ['nullable', 'in:selfie,office'],
        ]);

        foreach (['selfie_exempt', 'tracking_exempt', 'is_active'] as $flag) {
            $data[$flag] = $request->boolean($flag);
        }

        return $data;
    }

    /** Reference photo used to compare every selfie with this employee's face. */
    private function saveFacePhoto(Request $request, User $user): void
    {
        if (! $request->hasFile('face_photo')) {
            return;
        }

        $old = $user->face_photo_path;
        $path = app(SelfieService::class)->storePhoto($request->file('face_photo'), $user->id, 'reference');
        $user->update(['face_photo_path' => $path]);

        if ($old && $old !== $path) {
            Storage::disk(config('attendance.selfie_disk'))->delete($old);
        }
    }

    private function formData(User $employee): array
    {
        return [
            'employee' => $employee,
            'departments' => Department::orderBy('name')->get(),
            'locations' => WorkLocation::orderBy('name')->get(),
            'shifts' => Shift::orderBy('name')->get(),
            'policies' => SelfiePolicy::orderBy('interval_minutes')->get(),
        ];
    }
}
