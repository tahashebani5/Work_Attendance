<?php

namespace App\Services;

use App\Models\WorkLocation;

/**
 * Rotating QR code for a kiosk tablet at the office door. A code is valid for 30 to 60 seconds,
 * is signed with the app key and the area's kiosk token, and only works for that area.
 */
class KioskCode
{
    public const SECONDS = 30;

    public function current(WorkLocation $location, ?int $time = null): string
    {
        $window = intdiv($time ?? time(), self::SECONDS);

        return 'ATT1.'.$location->id.'.'.$window.'.'.$this->sign($location, $window);
    }

    /** The area the code belongs to, or null when it is unknown, forged or expired. */
    public function verify(?string $code, ?int $time = null): ?WorkLocation
    {
        if (! $code || ! preg_match('/^ATT1\.(\d+)\.(\d+)\.([a-f0-9]{20})$/', trim($code), $m)) {
            return null;
        }

        $location = WorkLocation::where('is_active', true)->whereNotNull('kiosk_token')->find((int) $m[1]);
        $now = intdiv($time ?? time(), self::SECONDS);
        $window = (int) $m[2];

        if (! $location || $window > $now || $window < $now - 1) {
            return null;
        }

        return hash_equals($this->sign($location, $window), $m[3]) ? $location : null;
    }

    private function sign(WorkLocation $location, int $window): string
    {
        return substr(hash_hmac('sha256', $location->id.'|'.$window.'|'.$location->kiosk_token, (string) config('app.key')), 0, 20);
    }
}
