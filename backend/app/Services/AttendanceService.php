<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Device;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class AttendanceService
{
    public function __construct(
        private GeoService $geo,
        private SelfieService $selfies,
        private LocationTracker $tracker,
    ) {}

    /**
     * @param  array{latitude: float, longitude: float, accuracy: float|null, is_mocked: bool}  $position
     */
    public function checkIn(User $user, array $position, UploadedFile $selfie): Attendance
    {
        [$location, $shift] = $this->assignment($user);
        $this->assertTrustedPosition($position);
        $this->assertInside($location, $position, 'check in');

        $now = CarbonImmutable::now();
        $today = $now->startOfDay();

        if (! $shift->worksOn($today)) {
            throw new AttendanceException('Today is not a working day in your shift.', 'not_work_day');
        }

        $start = $shift->startsAt($today);
        $end = $shift->endsAt($today);

        if ($now->lt($start->subMinutes(config('attendance.early_check_in_minutes')))) {
            throw new AttendanceException('It is too early to check in. Your shift starts at '.$start->format('H:i').'.', 'too_early');
        }

        if ($now->gte($end)) {
            throw new AttendanceException('Your shift has already ended for today.', 'shift_ended');
        }

        if ($user->attendances()->whereDate('work_date', $today)->exists()) {
            throw new AttendanceException('You have already checked in today.', 'already_checked_in');
        }

        $lateMinutes = $now->gt($start->addMinutes($shift->grace_minutes))
            ? (int) $start->diffInMinutes($now)
            : 0;

        return DB::transaction(function () use ($user, $location, $shift, $position, $selfie, $now, $today, $lateMinutes) {
            $attendance = $user->attendances()->create([
                'work_location_id' => $location->id,
                'shift_id' => $shift->id,
                'work_date' => $today->toDateString(),
                'check_in_at' => $now,
                'check_in_lat' => $position['latitude'],
                'check_in_lng' => $position['longitude'],
                'check_in_accuracy' => $position['accuracy'],
                'check_in_selfie' => $this->selfies->storePhoto($selfie, $user->id, 'checkin'),
                'status' => $lateMinutes > 0 ? 'late' : 'on_time',
                'late_minutes' => $lateMinutes,
                'last_ping_at' => $now,
            ]);

            $attendance->setRelation('user', $user);
            $attendance->update(['next_selfie_at' => $this->selfies->nextSelfieTime($attendance)]);
            $this->tracker->record($attendance, $position, 'check_in');

            return $attendance;
        });
    }

    public function checkOut(User $user, array $position, ?UploadedFile $selfie): Attendance
    {
        $attendance = $user->attendances()->open()->latest('check_in_at')->first();

        if (! $attendance) {
            throw new AttendanceException('You are not checked in.', 'not_checked_in');
        }

        [$location] = $this->assignment($user);
        $this->assertTrustedPosition($position);
        $this->assertInside($location, $position, 'check out');

        return DB::transaction(function () use ($attendance, $position, $selfie, $user) {
            $this->tracker->closeOngoingExit($attendance, now());

            $attendance->update([
                'check_out_at' => now(),
                'check_out_lat' => $position['latitude'],
                'check_out_lng' => $position['longitude'],
                'check_out_accuracy' => $position['accuracy'],
                'check_out_selfie' => $selfie ? $this->selfies->storePhoto($selfie, $user->id, 'checkout') : null,
                'worked_minutes' => (int) $attendance->check_in_at->diffInMinutes(now()),
                'next_selfie_at' => null,
            ]);

            $attendance->selfieRequests()->where('status', 'pending')->update(['status' => 'missed']);

            return $attendance->fresh();
        });
    }

    /** Close an attendance that the employee forgot to check out of. */
    public function autoCheckOut(Attendance $attendance): void
    {
        $end = $attendance->shift?->endsAt(CarbonImmutable::parse($attendance->work_date)) ?? now();

        $this->tracker->closeOngoingExit($attendance, $end);

        $attendance->update([
            'check_out_at' => $end,
            'auto_checked_out' => true,
            'worked_minutes' => (int) $attendance->check_in_at->diffInMinutes($end),
            'next_selfie_at' => null,
        ]);

        $attendance->selfieRequests()->where('status', 'pending')->update(['status' => 'missed']);
    }

    /**
     * Links the device to the employee. The first device is approved automatically;
     * any later device needs an admin's approval.
     */
    public function registerDevice(User $user, array $data): Device
    {
        $device = $user->devices()->firstOrNew(['device_uid' => $data['device_uid']]);

        if (! $device->exists) {
            $firstDevice = ! $user->devices()->exists();
            $device->is_approved = $firstDevice;
            $device->approved_at = $firstDevice ? now() : null;
        }

        $device->fill([
            'platform' => $data['platform'] ?? $device->platform,
            'model' => $data['model'] ?? $device->model,
            'app_version' => $data['app_version'] ?? $device->app_version,
            'fcm_token' => $data['fcm_token'] ?? $device->fcm_token,
            'last_seen_at' => now(),
        ])->save();

        return $device;
    }

    /** @return array{0: \App\Models\WorkLocation, 1: \App\Models\Shift} */
    private function assignment(User $user): array
    {
        $location = $user->workLocation;
        $shift = $user->shift;

        if (! $location || ! $location->is_active) {
            throw new AttendanceException('You are not assigned to a work location. Contact your admin.', 'no_location');
        }

        if (! $shift) {
            throw new AttendanceException('You are not assigned to a shift. Contact your admin.', 'no_shift');
        }

        return [$location, $shift];
    }

    private function assertTrustedPosition(array $position): void
    {
        if (config('attendance.block_mock_location') && $position['is_mocked']) {
            throw new AttendanceException('Fake location detected. Turn off any fake GPS app and try again.', 'mock_location', 403);
        }

        $max = config('attendance.max_gps_accuracy');

        if ($position['accuracy'] !== null && $position['accuracy'] > $max) {
            throw new AttendanceException("Your GPS signal is weak (±{$position['accuracy']} m). Move near a window or outside and try again.", 'low_accuracy');
        }
    }

    private function assertInside($location, array $position, string $action): void
    {
        $distance = $this->geo->distanceTo($location, $position['latitude'], $position['longitude']);

        if ($distance > $location->radius_meters) {
            throw new AttendanceException(
                sprintf('You are %d m away from %s. You can only %s inside the work area.', round($distance), $location->name, $action),
                'outside_area',
            );
        }
    }
}
