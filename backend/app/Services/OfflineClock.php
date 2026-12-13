<?php

namespace App\Services;

use App\Support\ServerClock;
use Carbon\CarbonImmutable;

/**
 * Works out when an offline check-in or check-out really happened. The phone's own clock is never trusted:
 * the phone sends its time-since-power-on at capture and at sync, and the server dates the action from those.
 *
 * Blocking flags send the item to admin review; notes are shown to admins but never block.
 */
class OfflineClock
{
    /** How far apart two time sources (or the GPS time) may be, in seconds. */
    public const TOLERANCE_SECONDS = 120;

    /** A GPS fix older than this (before the capture) is not used. */
    public const GPS_MAX_AGE_MS = 600_000;

    /** A phone clock further off than this gets the "phone clock was off" note. */
    public const PHONE_NOTE_SECONDS = 300;

    /**
     * @param  array<string, mixed>  $clock  the raw values the phone sent
     * @return array{at: ?CarbonImmutable, source: ?string, flags: list<string>, notes: list<string>, phone_offset: ?int, gps_at: ?CarbonImmutable, gps_offset: ?int}
     */
    public function resolve(array $clock, CarbonImmutable $receivedAt, int $userId): array
    {
        $tz = config('app.timezone');
        $flags = [];
        $notes = [];

        $eventElapsed = (int) ($clock['event_elapsed_ms'] ?? 0);
        $eventBoot = $this->id($clock['event_boot_id'] ?? null);
        $syncElapsed = (int) ($clock['sync_elapsed_ms'] ?? 0);
        $syncBoot = $this->id($clock['sync_boot_id'] ?? null);

        // 1. Same power-on at capture and at sync: receipt time minus the real time in between.
        $same = null;
        if ($eventBoot !== null && $eventBoot === $syncBoot && $syncElapsed >= $eventElapsed) {
            $same = $receivedAt->subMilliseconds($syncElapsed - $eventElapsed);
        }

        // 2. The phone rebooted: a server-signed time received earlier in the capture's power-on dates it.
        $anchored = null;
        $anchor = $clock['anchor'] ?? null;
        if (is_array($anchor) && ! empty($anchor['server_time'])) {
            if (! ServerClock::valid((string) $anchor['server_time'], isset($anchor['token']) ? (string) $anchor['token'] : null, $userId)) {
                $flags[] = 'anchor_invalid';
            } elseif ($eventBoot !== null && $this->id($anchor['boot_id'] ?? null) === $eventBoot && $eventElapsed >= (int) ($anchor['elapsed_ms'] ?? PHP_INT_MAX)) {
                $anchored = CarbonImmutable::parse((string) $anchor['server_time'])->setTimezone($tz)
                    ->addMilliseconds($eventElapsed - (int) $anchor['elapsed_ms']);
            }
        }

        // 3. Pick a time, and check the two sources agree.
        $at = $same ?? $anchored;
        $source = $same ? 'same_boot' : ($anchored ? 'anchor' : null);
        if ($same && $anchored && abs($same->diffInSeconds($anchored)) > self::TOLERANCE_SECONDS) {
            $flags[] = 'clock_mismatch';
        }
        if (! $at) {
            $flags[] = 'time_unverified';
        }

        // 4. Not in the future, and not older than offline actions may be.
        if ($at && ($at->gt($receivedAt) || $at->lt($receivedAt->subHours(config('attendance.offline_max_hours'))))) {
            $flags[] = 'time_out_of_range';
        }

        // 5. Satellite time of a recent GPS fix (Android): the phone clock does not control it.
        $gpsAt = null;
        $gpsOffset = null;
        $fixUtc = $clock['gps_fix_utc_ms'] ?? null;
        $fixElapsed = $clock['gps_fix_elapsed_ms'] ?? null;
        if ($fixUtc !== null && $fixElapsed !== null) {
            $age = $eventElapsed - (int) $fixElapsed;
            if ($age >= 0 && $age <= self::GPS_MAX_AGE_MS) {
                $gpsAt = CarbonImmutable::createFromTimestampMs((int) $fixUtc)->setTimezone($tz)->addMilliseconds($age);
                if ($at) {
                    $gpsOffset = (int) round($gpsAt->diffInSeconds($at));
                    if (abs($gpsOffset) > self::TOLERANCE_SECONDS) {
                        $flags[] = 'gps_time_mismatch';
                    }
                }
            }
        }

        // 6. Notes for admins, never blocking.
        $phoneOffset = null;
        if ($at && ! empty($clock['device_wall_time'])) {
            $phoneOffset = (int) round($at->diffInSeconds(CarbonImmutable::parse((string) $clock['device_wall_time'])));
            if (abs($phoneOffset) > self::PHONE_NOTE_SECONDS) {
                $notes[] = 'phone_clock_changed';
            }
        }
        if (array_key_exists('auto_time_enabled', $clock) && $clock['auto_time_enabled'] !== null && ! filter_var($clock['auto_time_enabled'], FILTER_VALIDATE_BOOL)) {
            $notes[] = 'auto_time_off';
        }

        return [
            'at' => $at?->setTimezone($tz),
            'source' => $source,
            'flags' => $flags,
            'notes' => $notes,
            'phone_offset' => $phoneOffset,
            'gps_at' => $gpsAt,
            'gps_offset' => $gpsOffset,
        ];
    }

    /** Boot ids are compared as text; an empty value is no id. */
    private function id(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : (string) $value;
    }
}
