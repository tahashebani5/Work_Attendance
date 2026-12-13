<?php

namespace App\Services;

use App\Models\WorkLocation;

class GeoService
{
    private const EARTH_RADIUS_M = 6371000;

    /** Great-circle distance in meters (haversine). */
    public function distanceMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return self::EARTH_RADIUS_M * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /** Distance from the area's center pin. */
    public function distanceTo(WorkLocation $location, float $lat, float $lng): float
    {
        return $this->distanceMeters($location->latitude, $location->longitude, $lat, $lng);
    }

    /** How far outside the area the point is, in meters (0 = inside). Works for circles and drawn polygons. */
    public function distanceOutside(WorkLocation $location, float $lat, float $lng): float
    {
        if (! $location->hasPolygon()) {
            return max(0, $this->distanceTo($location, $lat, $lng) - $location->radius_meters);
        }

        // Flat projection in meters around the point; precise enough at the size of a work area.
        $kx = cos(deg2rad($lat)) * 111320;
        $ky = 110540;
        $points = array_map(fn ($p) => [((float) $p[1] - $lng) * $kx, ((float) $p[0] - $lat) * $ky], $location->polygon);

        if ($this->containsOrigin($points)) {
            return 0;
        }

        $best = INF;
        $n = count($points);
        for ($i = 0; $i < $n; $i++) {
            $best = min($best, $this->originToSegment($points[$i], $points[($i + 1) % $n]));
        }

        return $best;
    }

    public function isInside(WorkLocation $location, float $lat, float $lng): bool
    {
        return $this->distanceOutside($location, $lat, $lng) <= 0;
    }

    /** Ray casting from (0, 0). */
    private function containsOrigin(array $points): bool
    {
        $inside = false;
        $n = count($points);
        for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
            [$xi, $yi] = $points[$i];
            [$xj, $yj] = $points[$j];
            if (($yi > 0) !== ($yj > 0) && 0 < ($xj - $xi) * (0 - $yi) / ($yj - $yi) + $xi) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }

    private function originToSegment(array $a, array $b): float
    {
        [$ax, $ay] = $a;
        [$bx, $by] = $b;
        $dx = $bx - $ax;
        $dy = $by - $ay;
        $len = $dx * $dx + $dy * $dy;
        $t = $len > 0 ? max(0, min(1, -($ax * $dx + $ay * $dy) / $len)) : 0;

        return sqrt(($ax + $t * $dx) ** 2 + ($ay + $t * $dy) ** 2);
    }
}
