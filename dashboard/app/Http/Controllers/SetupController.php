<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Admin-only setup pages: work areas, shifts, selfie rules, departments, holidays. */
class SetupController extends Controller
{
    // Work areas ------------------------------------------------------------

    public function locations(): View
    {
        return view('locations.index', ['locations' => $this->api->get('locations')['data']]);
    }

    public function createLocation(): View
    {
        return view('locations.form', ['l' => [
            'name' => '', 'latitude' => 32.8200, 'longitude' => 13.0100, 'radius_meters' => 150,
            'shape' => 'circle', 'polygon' => null, 'wifi_bssids' => [], 'require_wifi' => false, 'is_active' => true,
        ]]);
    }

    public function storeLocation(Request $request): RedirectResponse
    {
        $result = $this->api->post('locations', $this->locationPayload($request));

        return $this->done('تمت إضافة منطقة العمل.', 'locations.edit', [$result['data']['id']]);
    }

    public function editLocation(int $id): View
    {
        return view('locations.form', ['l' => $this->api->get("locations/{$id}")['data']]);
    }

    public function updateLocation(Request $request, int $id): RedirectResponse
    {
        $this->api->put("locations/{$id}", $this->locationPayload($request));

        return $this->done('تم حفظ منطقة العمل.', 'locations.edit', [$id]);
    }

    public function destroyLocation(int $id): RedirectResponse
    {
        $this->api->delete("locations/{$id}");

        return $this->done('تم حذف منطقة العمل.', 'locations.index');
    }

    public function kiosk(int $id): RedirectResponse
    {
        $this->api->post("locations/{$id}/kiosk");

        return $this->done('تم إنشاء رابط جديد لشاشة QR. الرابط القديم توقف.', 'locations.edit', [$id]);
    }

    private function locationPayload(Request $request): array
    {
        return $request->only('name', 'address', 'latitude', 'longitude', 'radius_meters', 'shape', 'polygon', 'wifi_bssids') + [
            'require_wifi' => $request->boolean('require_wifi'),
            'is_active' => $request->boolean('is_active'),
        ];
    }

    // Shifts -----------------------------------------------------------------

    public function shifts(Request $request): View
    {
        $shifts = $this->api->get('shifts')['data'];
        $editing = $request->filled('edit') ? collect($shifts)->firstWhere('id', (int) $request->query('edit')) : null;

        return view('shifts.index', [
            'shifts' => $shifts,
            'shift' => $editing ?? ['name' => '', 'start_time' => '08:00', 'end_time' => '14:00', 'grace_minutes' => 15, 'work_days' => [7, 1, 2, 3, 4]],
        ]);
    }

    public function saveShift(Request $request, ?int $id = null): RedirectResponse
    {
        $data = $request->only('name', 'start_time', 'end_time', 'grace_minutes') + ['work_days' => array_map('intval', (array) $request->input('work_days', []))];
        $id ? $this->api->put("shifts/{$id}", $data) : $this->api->post('shifts', $data);

        return $this->done($id ? 'تم حفظ الدوام.' : 'تمت إضافة الدوام.', 'shifts.index');
    }

    public function destroyShift(int $id): RedirectResponse
    {
        $this->api->delete("shifts/{$id}");

        return $this->done('تم حذف الدوام.', 'shifts.index');
    }

    // Selfie rules -----------------------------------------------------------

    public function policies(Request $request): View
    {
        $result = $this->api->get('policies');
        $editing = $request->filled('edit') ? collect($result['data'])->firstWhere('id', (int) $request->query('edit')) : null;

        return view('policies.index', [
            'policies' => $result['data'],
            'without' => $result['employees_without_rule'] ?? 0,
            'policy' => $editing ?? ['name' => '', 'interval_minutes' => 60, 'response_minutes' => 5, 'randomize' => true, 'is_default' => false, 'is_active' => true],
        ]);
    }

    public function savePolicy(Request $request, ?int $id = null): RedirectResponse
    {
        $data = $request->only('name', 'interval_minutes', 'response_minutes') + [
            'randomize' => $request->boolean('randomize'),
            'is_default' => $request->boolean('is_default'),
            'is_active' => $request->boolean('is_active'),
        ];
        $id ? $this->api->put("policies/{$id}", $data) : $this->api->post('policies', $data);

        return $this->done($id ? 'تم حفظ القاعدة.' : 'تمت إضافة القاعدة.', 'policies.index');
    }

    public function destroyPolicy(int $id): RedirectResponse
    {
        $this->api->delete("policies/{$id}");

        return $this->done('تم حذف القاعدة.', 'policies.index');
    }

    // Departments ------------------------------------------------------------

    public function departments(Request $request): View
    {
        $departments = $this->api->get('departments')['data'];
        $editing = $request->filled('edit') ? collect($departments)->firstWhere('id', (int) $request->query('edit')) : null;

        return view('departments.index', [
            'departments' => $departments,
            'department' => $editing ?? ['name' => '', 'manager_id' => null],
            'lookups' => $this->api->get('lookups'),
        ]);
    }

    public function saveDepartment(Request $request, ?int $id = null): RedirectResponse
    {
        $data = $request->only('name', 'manager_id');
        $id ? $this->api->put("departments/{$id}", $data) : $this->api->post('departments', $data);

        return $this->done($id ? 'تم حفظ القسم.' : 'تمت إضافة القسم.', 'departments.index');
    }

    public function destroyDepartment(int $id): RedirectResponse
    {
        $this->api->delete("departments/{$id}");

        return $this->done('تم حذف القسم.', 'departments.index');
    }

    // Holidays ---------------------------------------------------------------

    public function holidays(Request $request): View
    {
        return view('holidays.index', ['result' => $this->api->get('holidays', ['year' => $request->query('year')])]);
    }

    public function storeHoliday(Request $request): RedirectResponse
    {
        $this->api->post('holidays', $request->only('name', 'starts_on', 'ends_on'));

        return $this->done('تمت إضافة العطلة.', 'holidays.index', ['year' => substr((string) $request->input('starts_on'), 0, 4)]);
    }

    public function destroyHoliday(int $id): RedirectResponse
    {
        $this->api->delete("holidays/{$id}");

        return $this->done('تم حذف العطلة.');
    }
}
