<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\WorkLocation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class WorkLocationController extends Controller
{
    public function index(): View
    {
        return view('admin.locations.index', ['locations' => WorkLocation::withCount('users')->orderBy('name')->get()]);
    }

    public function create(): View
    {
        return view('admin.locations.form', ['location' => new WorkLocation(['radius_meters' => 150, 'is_active' => true, 'latitude' => 32.8872, 'longitude' => 13.1913])]);
    }

    public function store(Request $request): RedirectResponse
    {
        WorkLocation::create($this->validated($request));

        return redirect()->route('admin.locations.index')->with('status', __('Work area created.'));
    }

    public function edit(WorkLocation $location): View
    {
        return view('admin.locations.form', compact('location'));
    }

    public function update(Request $request, WorkLocation $location): RedirectResponse
    {
        $location->update($this->validated($request));

        return redirect()->route('admin.locations.index')->with('status', __('Work area updated.'));
    }

    public function destroy(WorkLocation $location): RedirectResponse
    {
        $location->delete();

        return redirect()->route('admin.locations.index')->with('status', __('Work area deleted.'));
    }

    /** A new secret link for the QR kiosk tablet; the old link stops working. */
    public function newKioskLink(WorkLocation $location): RedirectResponse
    {
        $location->forceFill(['kiosk_token' => Str::random(40)])->save();

        return redirect()->route('admin.locations.edit', $location)->with('status', __('New kiosk link created. Open it on the tablet at the entrance.'))->withFragment('kiosk');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'address' => ['nullable', 'string', 'max:191'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'radius_meters' => ['required', 'integer', 'min:30', 'max:5000'],
            'shape' => ['nullable', 'in:circle,polygon'],
            'polygon' => ['nullable', 'string', 'max:20000'],
            'wifi_bssids' => ['nullable', 'string', 'max:2000'],
        ]);

        $polygon = null;
        if (($data['shape'] ?? 'circle') === 'polygon') {
            $points = json_decode($data['polygon'] ?? '', true);
            $valid = is_array($points) && count($points) >= 3 && count($points) <= 100 && collect($points)->every(
                fn ($p) => is_array($p) && count($p) === 2 && is_numeric($p[0]) && is_numeric($p[1]) && abs($p[0]) <= 90 && abs($p[1]) <= 180
            );
            if (! $valid) {
                throw ValidationException::withMessages(['polygon' => __('Draw the area with at least 3 points on the map.')]);
            }
            $polygon = array_map(fn ($p) => [round((float) $p[0], 7), round((float) $p[1], 7)], $points);
            // The center (used for the map and distances) is the middle of the shape.
            $data['latitude'] = round(collect($polygon)->avg(0), 7);
            $data['longitude'] = round(collect($polygon)->avg(1), 7);
        }

        $bssids = collect(preg_split('/[\s,;]+/', strtolower($data['wifi_bssids'] ?? '')))->filter()->unique()->values();
        $bad = $bssids->reject(fn ($b) => preg_match('/^([0-9a-f]{2}:){5}[0-9a-f]{2}$/', $b));
        if ($bad->isNotEmpty()) {
            throw ValidationException::withMessages(['wifi_bssids' => __('Not a valid Wi-Fi address (BSSID): :v. Use the form aa:bb:cc:dd:ee:ff.', ['v' => $bad->first()])]);
        }

        unset($data['shape']);

        return array_merge($data, [
            'polygon' => $polygon,
            'wifi_bssids' => $bssids->isEmpty() ? null : $bssids->join("\n"),
            'require_wifi' => $request->boolean('require_wifi') && $bssids->isNotEmpty(),
            'is_active' => $request->boolean('is_active'),
        ]);
    }
}
