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

    public function distanceTo(WorkLocation $location, float $lat, float $lng): float
    {
        return $this->distanceMeters($location->latitude, $location->longitude, $lat, $lng);
    }

    public function isInside(WorkLocation $location, float $lat, float $lng): bool
    {
        return $this->distanceTo($location, $lat, $lng) <= $location->radius_meters;
    }
}
