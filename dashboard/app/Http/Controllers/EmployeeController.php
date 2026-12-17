<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EmployeeController extends Controller
{
    private const FIELDS = ['name', 'email', 'employee_code', 'password', 'phone', 'department_id', 'annual_leave_days', 'job_title',
        'work_location_id', 'shift_id', 'selfie_policy_id', 'check_in_photo', 'check_in_photo_kind'];

    public function index(Request $request): View
    {
        $filters = $request->only('q', 'area', 'shift', 'department', 'status', 'per_page', 'page');

        return view('employees.index', [
            'result' => $this->api->get('employees', $filters),
            'lookups' => $this->api->get('lookups'),
            'filters' => $filters,
        ]);
    }

    public function show(int $id): View
    {
        return view('employees.show', [
            'e' => $this->api->get("employees/{$id}")['data'],
            'lookups' => $this->api->get('lookups'),
        ]);
    }

    public function create(): View
    {
        return view('employees.form', ['e' => ['is_active' => true, 'annual_leave_days' => 30], 'lookups' => $this->api->get('lookups')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $result = $this->api->post('employees', $this->payload($request), ['face_photo' => $request->file('face_photo')]);

        return $this->done('تمت إضافة الموظف. يمكنه الآن تسجيل الدخول من التطبيق.', 'employees.show', [$result['data']['id']]);
    }

    public function edit(int $id): View
    {
        return view('employees.form', ['e' => $this->api->get("employees/{$id}")['data'], 'lookups' => $this->api->get('lookups')]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        // POST (multipart) so a new face photo can be sent with the form.
        $this->api->post("employees/{$id}", $this->payload($request), ['face_photo' => $request->file('face_photo')]);

        return $this->done('تم حفظ بيانات الموظف.', 'employees.show', [$id]);
    }

    public function approveDevice(int $device): RedirectResponse
    {
        $this->api->post("devices/{$device}/approve");

        return $this->done('تمت الموافقة على الهاتف. يمكن للموظف استخدام التطبيق الآن.');
    }

    public function removeDevice(int $device): RedirectResponse
    {
        $this->api->delete("devices/{$device}");

        return $this->done('تمت إزالة الهاتف. على الموظف تسجيل الدخول من جديد.');
    }

    public function addAssignment(Request $request, int $id): RedirectResponse
    {
        $this->api->post("employees/{$id}/assignments", $request->only('shift_id', 'work_location_id', 'starts_on', 'ends_on', 'note'));

        return $this->done('تمت إضافة جدول الدوام.');
    }

    public function removeAssignment(int $assignment): RedirectResponse
    {
        $this->api->delete("assignments/{$assignment}");

        return $this->done('تم حذف جدول الدوام.');
    }

    public function onBehalf(Request $request, int $id): RedirectResponse
    {
        $result = $this->api->post("employees/{$id}/on-behalf", $request->only('action', 'reason', 'at'));

        return $this->done($result['message'] ?? 'تم التسجيل.');
    }

    public function photoRule(Request $request): RedirectResponse
    {
        $result = $this->api->post('employees/photo-rule', [
            'employee_ids' => array_map('intval', (array) $request->input('employee_ids', [])),
            'check_in_photo' => $request->input('check_in_photo'),
            'check_in_photo_kind' => $request->input('check_in_photo_kind'),
            'reason' => $request->input('reason'),
        ]);

        return $this->done('تم تحديث قاعدة الصورة لـ '.($result['changed'] ?? 0).' موظف.');
    }

    private function payload(Request $request): array
    {
        return $request->only(self::FIELDS) + [
            'is_active' => $request->boolean('is_active'),
            'selfie_exempt' => $request->boolean('selfie_exempt'),
            'tracking_exempt' => $request->boolean('tracking_exempt'),
        ];
    }
}
