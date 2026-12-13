<?php

namespace App\Services;

use App\Models\AreaExit;
use App\Models\Attendance;
use App\Models\EmployeeRequest;
use App\Models\LocationPing;
use Carbon\CarbonInterface;

/**
 * Turns location reports from the phone into inside/outside state.
 * The server decides — a report from the phone is only a position.
 */
class LocationTracker
{
    public function __construct(private GeoService $geo, private PushNotifier $push) {}

    /**
     * @param  array{latitude: float, longitude: float, accuracy: float|null, is_mocked: bool, recorded_at?: mixed}  $position
     * @return array{inside: bool, distance: int, exit: AreaExit|null, ping: LocationPing}
     */
    public function record(Attendance $attendance, array $position, string $source = 'ping'): array
    {
        $location = $attendance->workLocation;
        $distance = (int) round($this->geo->distanceTo($location, $position['latitude'], $position['longitude']));
        $outside = $this->geo->distanceOutside($location, $position['latitude'], $position['longitude']);

        // A weak reading near the edge is not trusted as "outside": the circle of uncertainty still touches the area.
        $accuracy = (float) ($position['accuracy'] ?? 0);
        $inside = $outside <= min($accuracy, 100);

        // A fake location always counts as outside.
        if ($position['is_mocked']) {
            $inside = false;
        }

        $recordedAt = isset($position['recorded_at']) ? now()->parse($position['recorded_at']) : now();
        if ($recordedAt->isFuture()) {
            $recordedAt = now();
        }

        // A report saved on the phone while offline must not undo what newer reports already decided.
        $outOfOrder = $attendance->pings()->where('recorded_at', '>', $recordedAt)->exists();

        $ping = $attendance->pings()->create([
            'user_id' => $attendance->user_id,
            'latitude' => $position['latitude'],
            'longitude' => $position['longitude'],
            'accuracy' => $position['accuracy'],
            'distance_meters' => $distance,
            'is_inside' => $inside,
            'is_mocked' => $position['is_mocked'],
            'source' => $source,
            'sent_late' => (bool) ($position['sent_late'] ?? false),
            'recorded_at' => $recordedAt,
        ]);

        $attendance->update(['last_ping_at' => now(), 'signal_lost_at' => null]);

        $exit = $attendance->isOpen() && ! $attendance->user->tracking_exempt && ! $outOfOrder
            ? $this->updateExitState($attendance, $inside, $position, $recordedAt)
            : null;

        return ['inside' => $inside, 'distance' => $distance, 'exit' => $exit, 'ping' => $ping];
    }

    private function updateExitState(Attendance $attendance, bool $inside, array $position, CarbonInterface $at): ?AreaExit
    {
        $ongoing = $attendance->areaExits()->ongoing()->latest('exited_at')->first();

        if (! $inside && ! $ongoing) {
            // Approved permission or field work: being away is expected, no alarm.
            if (EmployeeRequest::outsideAllowed($attendance->user, $at)) {
                return null;
            }

            $exit = $attendance->areaExits()->create([
                'user_id' => $attendance->user_id,
                'exited_at' => $at,
                'exit_lat' => $position['latitude'],
                'exit_lng' => $position['longitude'],
                'status' => AreaExit::STATUS_OPEN,
            ]);

            $this->push->toUser(
                $attendance->user,
                'You left the work area',
                'Please go back to the work area or write the reason in the app.',
                ['type' => 'area_exit', 'area_exit_id' => $exit->id],
            );

            return $exit;
        }

        if ($inside && $ongoing) {
            $this->closeExit($attendance, $ongoing, $at);

            return $ongoing->fresh();
        }

        return $ongoing;
    }

    public function closeOngoingExit(Attendance $attendance, CarbonInterface $at): void
    {
        $attendance->areaExits()->ongoing()->get()->each(fn (AreaExit $exit) => $this->closeExit($attendance, $exit, $at));
    }

    private function closeExit(Attendance $attendance, AreaExit $exit, CarbonInterface $at): void
    {
        $minutes = (int) $exit->exited_at->diffInMinutes($at);

        $exit->update([
            'returned_at' => $at,
            'duration_minutes' => $minutes,
            // Back without a reason: still needs the admin to look at it.
            'status' => $exit->status === AreaExit::STATUS_OPEN ? AreaExit::STATUS_PENDING_REVIEW : $exit->status,
        ]);

        $attendance->increment('outside_minutes', $minutes);
    }
}
