<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\ShiftAssignment;
use App\Models\User;
use App\Services\AttendanceException;
use App\Services\AttendanceService;
use App\Services\SelfieService;
use App\Support\AdminPresenter as P;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * @tags Admin · Employees
 */
class EmployeeController extends Controller
{
    /** Employees list with filters. Managers only see their own departments. */
    public function index(Request $request): JsonResponse
    {
        $viewer = $request->user();
        $perPage = in_array($request->integer('per_page'), [25, 50, 100], true) ? $request->integer('per_page') : 25;

        $page = User::employees()->visibleTo($viewer)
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
            ->paginate($perPage);

        return response()->json(P::page($page, fn (User $u) => P::employee($u)) + [
            'totals' => [
                'all' => User::employees()->visibleTo($viewer)->count(),
                'active' => User::employees()->visibleTo($viewer)->where('is_active', true)->count(),
            ],
            'pending_devices' => $viewer->isAdmin()
                ? Device::with('user')->where('is_approved', false)->latest()->get()->map(fn (Device $d) => P::device($d))->values()
                : [],
        ]);
    }

    public function show(Request $request, User $employee): JsonResponse
    {
        abort_unless($employee->role === User::ROLE_EMPLOYEE && User::visibleTo($request->user())->whereKey($employee->id)->exists(), 404);

        $employee->load('workLocation', 'shift', 'selfiePolicy', 'department', 'devices', 'shiftAssignments.shift', 'shiftAssignments.workLocation');

        return response()->json(['data' => P::employee($employee, full: true)]);
    }

    /** Create an employee (multipart when a reference face photo is sent). */
    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $data['role'] = User::ROLE_EMPLOYEE;
        $user = User::create(Arr::except($data, 'face_photo'));
        $this->saveFacePhoto($request, $user);

        return response()->json(['message' => __('Employee created.'), 'data' => P::employee($user->fresh())], 201);
    }

    /** Update an employee. Send it as POST (multipart) or PUT (JSON). An empty password keeps the old one. */
    public function update(Request $request, User $employee): JsonResponse
    {
        abort_unless($employee->role === User::ROLE_EMPLOYEE, 404);
        $data = $this->validated($request, $employee);

        if (empty($data['password'])) {
            unset($data['password']);
        }

        $employee->update(Arr::except($data, 'face_photo'));
        $this->saveFacePhoto($request, $employee);

        return response()->json(['message' => __('Employee updated.'), 'data' => P::employee($employee->fresh())]);
    }

    public function approveDevice(Device $device): JsonResponse
    {
        $device->update(['is_approved' => true, 'approved_at' => now()]);
        AuditLog::record('approved', $device, [], $device->user->name.' · '.($device->model ?? $device->device_uid));

        return response()->json(['message' => __('Phone approved.')]);
    }

    /** Removes a phone; the employee must log in again (and the next phone needs approval). */
    public function removeDevice(Device $device): JsonResponse
    {
        $device->user->tokens()->where('name', $device->device_uid)->delete();
        AuditLog::record('removed', $device, [], $device->user->name.' · '.($device->model ?? $device->device_uid));
        $device->deleteQuietly();

        return response()->json(['message' => __('Phone removed.')]);
    }

    /** A dated shift / work area (rotation) that wins over the employee's default ones. */
    public function addAssignment(Request $request, User $employee): JsonResponse
    {
        $data = $request->validate([
            'shift_id' => ['required', 'exists:shifts,id'],
            'work_location_id' => ['nullable', 'exists:work_locations,id'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'note' => ['nullable', 'string', 'max:191'],
        ]);

        $assignment = $employee->shiftAssignments()->create($data);

        return response()->json(['message' => __('Shift schedule added.'), 'data' => P::assignment($assignment->load('shift', 'workLocation'))], 201);
    }

    public function removeAssignment(ShiftAssignment $assignment): JsonResponse
    {
        $assignment->delete();

        return response()->json(['message' => __('Shift schedule removed.')]);
    }

    /** Check an employee in or out on their behalf, with a reason (written to the permanent log). */
    public function onBehalf(Request $request, User $employee, AttendanceService $attendance): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:check_in,check_out'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
            'at' => ['nullable', 'date', 'before_or_equal:now'],
        ]);

        $at = isset($data['at']) ? CarbonImmutable::parse($data['at'], config('app.timezone')) : null;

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

            throw ValidationException::withMessages([$field => __($e->getMessage())]);
        }

        return response()->json(['message' => $data['action'] === 'check_in'
            ? __(':name was checked in on their behalf.', ['name' => $employee->name])
            : __(':name was checked out on their behalf.', ['name' => $employee->name])]);
    }

    /** Change the check-in photo rule for many employees at once; one log entry per employee that changed. */
    public function photoRule(Request $request): JsonResponse
    {
        $data = $request->validate([
            'employee_ids' => ['required', 'array', 'min:1'],
            'employee_ids.*' => ['integer', 'exists:users,id'],
            'check_in_photo' => ['required', 'in:default,required,off'],
            'check_in_photo_kind' => ['required', 'in:default,selfie,office'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ]);

        $values = [
            'check_in_photo' => $data['check_in_photo'] === 'default' ? null : $data['check_in_photo'],
            'check_in_photo_kind' => $data['check_in_photo_kind'] === 'default' ? null : $data['check_in_photo_kind'],
        ];

        $changed = DB::transaction(function () use ($data, $values) {
            $changed = 0;
            foreach (User::whereIn('id', $data['employee_ids'])->get() as $employee) {
                $diff = collect($values)
                    ->filter(fn ($new, $field) => $employee->{$field} !== $new)
                    ->map(fn ($new, $field) => [$employee->{$field}, $new])
                    ->all();

                if ($diff === []) {
                    continue;
                }

                // Quietly: this one entry, with the reason, replaces the generic "updated" entry.
                $employee->forceFill($values)->saveQuietly();
                AuditLog::record('photo_rule_changed', $employee, $diff, $employee->name, $data['reason']);
                $changed++;
            }

            return $changed;
        });

        return response()->json(['message' => trans_choice(':count employee updated.|:count employees updated.', $changed, ['count' => $changed]), 'changed' => $changed]);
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
            'selfie_exempt' => ['nullable', 'boolean'],
            'tracking_exempt' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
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
}
