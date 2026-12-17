<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\WorkLocation;
use App\Support\AdminPresenter as P;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * @tags Admin · Work areas
 */
class WorkLocationController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => WorkLocation::withCount('users')->orderBy('name')->get()->map(fn ($l) => P::location($l))->values()]);
    }

    public function show(WorkLocation $location): JsonResponse
    {
        return response()->json(['data' => P::location($location->loadCount('users'), withSecret: true)]);
    }

    public function store(Request $request): JsonResponse
    {
        $location = WorkLocation::create($this->validated($request));

        return response()->json(['message' => __('Work area created.'), 'data' => P::location($location, withSecret: true)], 201);
    }

    public function update(Request $request, WorkLocation $location): JsonResponse
    {
        $location->update($this->validated($request));

        return response()->json(['message' => __('Work area updated.'), 'data' => P::location($location, withSecret: true)]);
    }

    public function destroy(WorkLocation $location): JsonResponse
    {
        $location->delete();

        return response()->json(['message' => __('Work area deleted.')]);
    }

    /** A new secret link for the QR kiosk tablet; the old link stops working. */
    public function newKioskLink(WorkLocation $location): JsonResponse
    {
        $location->forceFill(['kiosk_token' => Str::random(40)])->save();

        return response()->json(['message' => __('New kiosk link created. Open it on the tablet at the entrance.'), 'data' => P::location($location, withSecret: true)]);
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
            // JSON text "[[lat, lng], …]" or an array of points.
            'polygon' => ['nullable'],
            'wifi_bssids' => ['nullable', 'string', 'max:2000'],
            'require_wifi' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $polygon = null;
        if (($data['shape'] ?? 'circle') === 'polygon') {
            $points = is_array($data['polygon'] ?? null) ? $data['polygon'] : json_decode((string) ($data['polygon'] ?? ''), true);
            $valid = is_array($points) && count($points) >= 3 && count($points) <= 100 && collect($points)->every(
                fn ($p) => is_array($p) && count($p) === 2 && is_numeric($p[0]) && is_numeric($p[1]) && abs($p[0]) <= 90 && abs($p[1]) <= 180
            );
            if (! $valid) {
                throw ValidationException::withMessages(['polygon' => __('Draw the area with at least 3 points on the map.')]);
            }
            $polygon = array_map(fn ($p) => [round((float) $p[0], 7), round((float) $p[1], 7)], array_values($points));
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
