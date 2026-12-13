<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendanceEvent;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\EmployeeRequest;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkLocation;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class AttendanceService
{
    public function __construct(
        private GeoService $geo,
        private SelfieService $selfies,
        private LocationTracker $tracker,
        private KioskCode $kiosk,
        private FaceMatcher $faces,
        private PushNotifier $push,
    ) {}

    /**
     * Check-in from the phone, now.
     *
     * @param  array{latitude: float, longitude: float, accuracy: float|null, is_mocked: bool}  $position
     * @param  array{qr_code?: string|null, wifi_bssid?: string|null, device?: Device|null, method?: string|null, client_request_id?: string|null}  $proof
     */
    public function checkIn(User $user, array $position, ?UploadedFile $photo, array $proof = []): Attendance
    {
        if ($replay = $this->replayed($user, $proof['client_request_id'] ?? null, AttendanceEvent::TYPE_IN)) {
            return $replay;
        }

        $now = CarbonImmutable::now();
        $auto = ($proof['method'] ?? null) === 'auto';
        if ($auto && Setting::attendanceMode() !== 'auto') {
            throw new AttendanceException('Automatic check-in is turned off. Check in with the button.', 'auto_mode_off');
        }

        [$location] = $this->assignment($user, $now->startOfDay());
        $this->assertTrustedDevice($proof['device'] ?? null);
        // Automatic check-in only proves arrival in the area: no QR code or field work instead.
        $method = $this->assertAtWork($user, $location, $position, $proof, 'check in', $now, requireArea: $auto);

        return $this->recordCheckIn($user, $now, $position, $photo, $auto ? 'auto' : $method, [
            'device_id' => ($proof['device'] ?? null)?->id,
            'client_request_id' => $proof['client_request_id'] ?? null,
            'photo_kind' => $photo ? $user->checkInPhotoKind() : null,
        ]);
    }

    public function checkOut(User $user, array $position, ?UploadedFile $photo, array $proof = []): Attendance
    {
        if ($replay = $this->replayed($user, $proof['client_request_id'] ?? null, AttendanceEvent::TYPE_OUT)) {
            return $replay;
        }

        $attendance = $user->attendances()->open()->with('workLocation', 'shift')->latest('check_in_at')->first();

        if (! $attendance) {
            throw new AttendanceException('You are not checked in.', 'not_checked_in');
        }

        $now = CarbonImmutable::now();
        $location = $attendance->workLocation ?? $this->assignment($user, CarbonImmutable::parse($attendance->work_date))[0];
        $method = $this->assertAtWork($user, $location, $position, $proof, 'check out', $now);

        return $this->recordCheckOut($attendance, $now, $position, $photo, $method, [
            'device_id' => ($proof['device'] ?? null)?->id,
            'client_request_id' => $proof['client_request_id'] ?? null,
            'photo_kind' => $photo ? $user->checkInPhotoKind() : null,
        ]);
    }

    /**
     * Records a check-in at $at. Shared by the phone, automatic check-in, the admin (on behalf) and offline sync:
     * it holds the shift, window and lateness rules, the permanent event and the day summary.
     * Presence (area, QR, device) is the caller's job. Without a position the work area's point is stored.
     * The photo is an upload, or the path of one already stored (an offline item approved later).
     *
     * @param  array{device_id?: int|null, actor_id?: int|null, reason?: string|null, client_request_id?: string|null, photo_kind?: string|null, offline?: bool, enforce_window?: bool}  $meta
     */
    public function recordCheckIn(User $user, CarbonImmutable $at, ?array $position, UploadedFile|string|null $photo, string $method, array $meta = []): Attendance
    {
        $day = $at->startOfDay();
        [$location, $shift] = $this->assignment($user, $day);

        if ($meta['enforce_window'] ?? true) {
            if (! $shift->worksOn($day)) {
                throw new AttendanceException('Today is not a working day in your shift.', 'not_work_day');
            }

            $start = $shift->startsAt($day);
            if ($at->lt($start->subMinutes(config('attendance.early_check_in_minutes')))) {
                throw new AttendanceException('It is too early to check in. Your shift starts at '.$start->format('H:i').'.', 'too_early');
            }

            if ($at->gte($shift->endsAt($day))) {
                throw new AttendanceException('Your shift has already ended for today.', 'shift_ended');
            }
        }

        if ($user->attendances()->whereDate('work_date', $day)->exists()) {
            throw isset($meta['actor_id'])
                ? new AttendanceException('The employee already has a check-in on this day.', 'already_checked_in')
                : new AttendanceException('You have already checked in today.', 'already_checked_in');
        }

        $late = $this->lateMinutes($shift, $day, $at);
        $offline = (bool) ($meta['offline'] ?? false);
        // Only a phone checking in right now starts selfies and tracking for the day.
        $live = $position !== null && ! $offline && empty($meta['actor_id']);
        $position ??= ['latitude' => $location->latitude, 'longitude' => $location->longitude, 'accuracy' => null];
        $kind = $photo ? ($meta['photo_kind'] ?? 'selfie') : null;

        try {
            $attendance = DB::transaction(function () use ($user, $location, $shift, $position, $photo, $at, $day, $late, $method, $meta, $offline, $live, $kind) {
                $attendance = $user->attendances()->create([
                    'work_location_id' => $location->id,
                    'shift_id' => $shift->id,
                    'work_date' => $day->toDateString(),
                    'check_in_at' => $at,
                    'check_in_lat' => $position['latitude'],
                    'check_in_lng' => $position['longitude'],
                    'check_in_accuracy' => $position['accuracy'],
                    'check_in_selfie' => $photo instanceof UploadedFile ? $this->selfies->storePhoto($photo, $user->id, 'checkin') : $photo,
                    'check_in_photo_kind' => $kind,
                    'check_in_method' => $method,
                    'check_in_offline' => $offline,
                    'check_in_by' => $meta['actor_id'] ?? null,
                    'status' => $late > 0 ? 'late' : 'on_time',
                    'late_minutes' => $late,
                    'last_ping_at' => $live ? $at : null,
                ]);

                AttendanceEvent::record($attendance, AttendanceEvent::TYPE_IN, $this->eventData($method, $at, $position, $attendance->check_in_selfie, $kind, $meta));

                if ($live) {
                    $attendance->setRelation('user', $user);
                    $attendance->setRelation('workLocation', $location);
                    $attendance->update(['next_selfie_at' => $this->selfies->nextSelfieTime($attendance)]);
                    $this->tracker->record($attendance, $position, 'check_in');
                }

                return $attendance;
            });
        } catch (UniqueConstraintViolationException $e) {
            // The same request arrived twice at once: return what the first one saved.
            return $this->replayed($user, $meta['client_request_id'] ?? null, AttendanceEvent::TYPE_IN) ?? throw $e;
        }

        // Only selfies are compared with the employee's face; an office photo has no face to match.
        if ($kind === 'selfie') {
            $this->faces->scoreLater($user->face_photo_path, $attendance->check_in_selfie,
                fn (float $score) => Attendance::whereKey($attendance->id)->update(['check_in_face_score' => $score]));
        }

        return $attendance;
    }

    /**
     * Records the check-out of a day at $at: an open day, or one marked "check-out not recorded" (the flag is cleared).
     *
     * @param  array{device_id?: int|null, actor_id?: int|null, reason?: string|null, client_request_id?: string|null, photo_kind?: string|null, offline?: bool}  $meta
     */
    public function recordCheckOut(Attendance $attendance, CarbonImmutable $at, ?array $position, UploadedFile|string|null $photo, string $method, array $meta = []): Attendance
    {
        if ($attendance->check_out_at !== null) {
            throw new AttendanceException('This day is already checked out.', 'already_checked_out');
        }

        if ($at->lt($attendance->check_in_at)) {
            throw new AttendanceException('The check-out cannot be before the check-in ('.$attendance->check_in_at->format('Y-m-d H:i').').', 'before_check_in');
        }

        $attendance->loadMissing('shift');
        $kind = $photo ? ($meta['photo_kind'] ?? 'selfie') : null;

        try {
            return DB::transaction(function () use ($attendance, $at, $position, $photo, $method, $meta, $kind) {
                $previous = $attendance->currentEvent(AttendanceEvent::TYPE_OUT);
                $this->tracker->closeOngoingExit($attendance, $at);

                $attendance->update([
                    'check_out_at' => $at,
                    'check_out_lat' => $position['latitude'] ?? null,
                    'check_out_lng' => $position['longitude'] ?? null,
                    'check_out_accuracy' => $position['accuracy'] ?? null,
                    'check_out_selfie' => $photo instanceof UploadedFile ? $this->selfies->storePhoto($photo, $attendance->user_id, 'checkout') : $photo,
                    'check_out_photo_kind' => $kind,
                    'check_out_method' => $method,
                    'check_out_offline' => (bool) ($meta['offline'] ?? false),
                    'check_out_by' => $meta['actor_id'] ?? null,
                    'check_out_missing' => false,
                    'worked_minutes' => (int) $attendance->check_in_at->diffInMinutes($at),
                    'overtime_minutes' => $this->overtimeMinutes($attendance->shift, $attendance->work_date, $at),
                    'early_leave_minutes' => $this->earlyLeaveMinutes($attendance->shift, $attendance->work_date, $at),
                    'next_selfie_at' => null,
                ]);

                AttendanceEvent::record($attendance, AttendanceEvent::TYPE_OUT,
                    $this->eventData($method, $at, $position, $attendance->check_out_selfie, $kind, $meta) + ['supersedes_id' => $previous?->id]);

                $attendance->selfieRequests()->where('status', 'pending')->update(['status' => 'missed']);

                return $attendance->fresh();
            });
        } catch (UniqueConstraintViolationException $e) {
            return $this->replayed($attendance->user, $meta['client_request_id'] ?? null, AttendanceEvent::TYPE_OUT) ?? throw $e;
        }
    }

    private function eventData(string $method, CarbonImmutable $at, ?array $position, ?string $photo, ?string $kind, array $meta): array
    {
        return [
            'method' => $method,
            'occurred_at' => $at,
            'latitude' => $position['latitude'] ?? null,
            'longitude' => $position['longitude'] ?? null,
            'accuracy' => $position['accuracy'] ?? null,
            'selfie' => $photo,
            'photo_kind' => $kind,
            'device_id' => $meta['device_id'] ?? null,
            'actor_id' => $meta['actor_id'] ?? null,
            'reason' => $meta['reason'] ?? null,
            'client_request_id' => $meta['client_request_id'] ?? null,
            'offline' => (bool) ($meta['offline'] ?? false),
        ];
    }

    /** The day an earlier request with this id already recorded, so a resend does not record twice. */
    private function replayed(User $user, ?string $requestId, string $type): ?Attendance
    {
        if ($requestId === null || $requestId === '') {
            return null;
        }

        $event = AttendanceEvent::where('user_id', $user->id)->where('client_request_id', $requestId)->first();
        if (! $event) {
            return null;
        }

        if ($event->type !== $type) {
            throw new AttendanceException('This request was already used for another action.', 'request_id_reused');
        }

        return Attendance::with('workLocation')->find($event->attendance_id);
    }

    /**
     * The employee forgot to check out: the day is marked "check-out not recorded" and sent to admin
     * review (proposal section 4). No check-out time is invented; an admin or a correction sets it.
     */
    public function markMissingCheckOut(Attendance $attendance): void
    {
        $end = $attendance->shift?->endsAt(CarbonImmutable::parse($attendance->work_date)) ?? now();

        $this->tracker->closeOngoingExit($attendance, $end);

        $attendance->update([
            'check_out_missing' => true,
            'next_selfie_at' => null,
        ]);

        $attendance->selfieRequests()->where('status', 'pending')->update(['status' => 'missed']);

        $employee = $attendance->user;
        $date = $attendance->work_date->toDateString();
        User::where('role', User::ROLE_ADMIN)->where('is_active', true)->get()
            ->merge($employee->managers())
            ->unique('id')
            ->each(fn (User $reviewer) => $this->push->toUser($reviewer, "{$employee->name} did not check out",
                "Check-out not recorded on {$date}. Please review the day.",
                ['type' => 'missing_check_out', 'employee' => $employee->name, 'date' => $date, 'attendance_id' => $attendance->id]));
    }

    /**
     * Apply an approved correction: set the check-in and/or check-out time of a day,
     * creating the day when the employee never checked in.
     */
    public function applyCorrection(EmployeeRequest $request): Attendance
    {
        $user = $request->user;
        $date = CarbonImmutable::parse($request->starts_on->toDateString());
        $schedule = $user->scheduleOn($date);
        $shift = $schedule['shift'];
        $location = $schedule['location'];

        $attendance = $user->attendances()->whereDate('work_date', $date)->first();
        $before = $attendance?->only(['check_in_at', 'check_out_at']);

        $checkIn = $request->start_time ? CarbonImmutable::parse($date->toDateString().' '.$request->start_time) : $attendance?->check_in_at;
        $checkOut = $request->end_time ? CarbonImmutable::parse($date->toDateString().' '.$request->end_time) : $attendance?->check_out_at;
        if ($checkIn && $checkOut && $checkOut->lessThanOrEqualTo($checkIn)) {
            $checkOut = $checkOut->addDay(); // night shift
        }

        if (! $checkIn) {
            throw new AttendanceException('A check-in time is needed for a day with no attendance.', 'correction_needs_check_in');
        }

        $late = $shift ? $this->lateMinutes($shift, $date, CarbonImmutable::parse($checkIn)) : 0;

        $data = [
            'check_in_at' => $checkIn,
            'check_out_at' => $checkOut,
            'status' => $late > 0 ? 'late' : 'on_time',
            'late_minutes' => $late,
            'worked_minutes' => $checkOut ? (int) CarbonImmutable::parse($checkIn)->diffInMinutes($checkOut) : null,
            'overtime_minutes' => $checkOut ? $this->overtimeMinutes($shift, $date, $checkOut) : 0,
            'early_leave_minutes' => $checkOut ? $this->earlyLeaveMinutes($shift, $date, CarbonImmutable::parse($checkOut)) : 0,
            'check_out_missing' => $checkOut ? false : (bool) $attendance?->check_out_missing,
            'auto_checked_out' => false,
            'corrected' => true,
            'next_selfie_at' => $checkOut ? null : $attendance?->next_selfie_at,
        ];

        if ($attendance) {
            $attendance->update($data);
        } else {
            $attendance = $user->attendances()->create($data + [
                'work_location_id' => $location?->id,
                'shift_id' => $shift?->id,
                'work_date' => $date->toDateString(),
                'check_in_lat' => $location?->latitude ?? 0,
                'check_in_lng' => $location?->longitude ?? 0,
                'check_in_method' => 'correction',
            ]);
        }

        // The corrected times are new events that supersede the old ones; the old ones stay visible.
        foreach ([AttendanceEvent::TYPE_IN => $request->start_time ? $checkIn : null, AttendanceEvent::TYPE_OUT => $request->end_time ? $checkOut : null] as $type => $at) {
            if ($at) {
                AttendanceEvent::record($attendance, $type, [
                    'method' => 'correction',
                    'occurred_at' => $at,
                    'actor_id' => $request->reviewed_by,
                    'reason' => $request->reason,
                    'supersedes_id' => $attendance->currentEvent($type)?->id,
                ]);
            }
        }

        AuditLog::record('corrected', $attendance, [
            'check_in_at' => [$before['check_in_at'] ?? null, $attendance->check_in_at?->format('Y-m-d H:i')],
            'check_out_at' => [$before['check_out_at'] ?? null, $attendance->check_out_at?->format('Y-m-d H:i')],
        ], $user->name.' · '.$date->toDateString());

        return $attendance;
    }

    /**
     * An admin checks the employee in (proposal 5.5). No location or device checks: the admin is not there.
     * $at defaults to now; the written reason is required and kept in the event and the permanent log.
     */
    public function checkInOnBehalf(User $employee, User $admin, string $reason, ?CarbonImmutable $at = null): Attendance
    {
        $reason = $this->assertReason($reason);
        $at ??= CarbonImmutable::now();
        $day = $at->startOfDay();

        if ($at->gt(now())) {
            throw new AttendanceException('The time cannot be in the future.', 'future_time');
        }

        return DB::transaction(function () use ($employee, $admin, $reason, $at, $day) {
            // No area, device or shift-window checks: the admin is not there and may record an exceptional day.
            $attendance = $this->recordCheckIn($employee, $at, null, null, 'on_behalf',
                ['actor_id' => $admin->id, 'reason' => $reason, 'enforce_window' => false]);

            AuditLog::record('checked_in_on_behalf', $attendance, ['at' => $at->format('Y-m-d H:i')],
                $employee->name.' · '.$day->toDateString(), $reason);

            return $attendance;
        });
    }

    /**
     * An admin checks the employee out: the open day, or a day marked "check-out not recorded".
     */
    public function checkOutOnBehalf(User $employee, User $admin, string $reason, ?CarbonImmutable $at = null): Attendance
    {
        $reason = $this->assertReason($reason);
        $at ??= CarbonImmutable::now();

        // The day the time belongs to: the latest one without a check-out that began before it.
        // With several days marked "check-out not recorded", the admin closes each one by its own time.
        $unclosed = $employee->attendances()->whereNull('check_out_at')->with('shift')->latest('check_in_at');
        $attendance = (clone $unclosed)->where('check_in_at', '<=', $at)->first() ?? $unclosed->first();

        if (! $attendance) {
            throw new AttendanceException('The employee is not checked in.', 'not_checked_in');
        }

        if ($at->gt(now())) {
            throw new AttendanceException('The time cannot be in the future.', 'future_time');
        }

        return DB::transaction(function () use ($attendance, $employee, $admin, $reason, $at) {
            $attendance = $this->recordCheckOut($attendance, $at, null, null, 'on_behalf', ['actor_id' => $admin->id, 'reason' => $reason]);

            AuditLog::record('checked_out_on_behalf', $attendance, ['at' => $at->format('Y-m-d H:i')],
                $employee->name.' · '.$attendance->work_date->toDateString(), $reason);

            return $attendance;
        });
    }

    /** A clear written reason: at least 10 characters once spaces are trimmed. */
    private function assertReason(string $reason): string
    {
        $reason = trim($reason);

        if (mb_strlen($reason) < 10) {
            throw new AttendanceException('Write a clear reason (at least 10 characters).', 'reason_required');
        }

        return $reason;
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
            'is_rooted' => (bool) ($data['is_rooted'] ?? $device->is_rooted),
            'is_emulator' => (bool) ($data['is_emulator'] ?? $device->is_emulator),
            'fcm_token' => $data['fcm_token'] ?? $device->fcm_token,
            'last_seen_at' => now(),
        ])->save();

        return $device;
    }

    public function lateMinutes(Shift $shift, CarbonInterface $day, CarbonInterface $at): int
    {
        $start = $shift->startsAt($day);

        return $at->gt($start->addMinutes($shift->grace_minutes)) ? (int) $start->diffInMinutes($at) : 0;
    }

    public function overtimeMinutes(?Shift $shift, CarbonInterface $day, CarbonInterface $checkOut): int
    {
        if (! $shift) {
            return 0;
        }

        $end = $shift->endsAt(CarbonImmutable::parse($day->toDateString()));
        $extra = $checkOut->gt($end) ? (int) $end->diffInMinutes($checkOut) : 0;

        return $extra >= config('attendance.overtime_min_minutes') ? $extra : 0;
    }

    /** Minutes the check-out came before the scheduled end of the shift (no grace), else 0. */
    public function earlyLeaveMinutes(?Shift $shift, CarbonInterface $day, CarbonInterface $checkOut): int
    {
        if (! $shift) {
            return 0;
        }

        $end = $shift->endsAt(CarbonImmutable::parse($day->toDateString()));

        return $checkOut->lt($end) ? (int) $checkOut->diffInMinutes($end) : 0;
    }

    /** @return array{0: WorkLocation, 1: Shift} */
    private function assignment(User $user, CarbonInterface $day): array
    {
        $schedule = $user->scheduleOn($day);
        $location = $schedule['location'];
        $shift = $schedule['shift'];

        if (! $location || ! $location->is_active) {
            throw new AttendanceException('You are not assigned to a work location. Contact your admin.', 'no_location');
        }

        if (! $shift) {
            throw new AttendanceException('You are not assigned to a shift. Contact your admin.', 'no_shift');
        }

        return [$location, $shift];
    }

    private function assertTrustedDevice(?Device $device): void
    {
        if ($device && config('attendance.block_rooted_devices') && ($device->is_rooted || $device->is_emulator)) {
            throw new AttendanceException('This phone is rooted, jailbroken or an emulator. Attendance is not allowed from it.', 'rooted_device', 403);
        }
    }

    /**
     * The employee must prove they are at work: a valid kiosk QR code of their area, or a trusted GPS
     * position inside the area. Approved field work for the day removes the area check.
     * Areas that require Wi-Fi also need the phone to be on one of the area's access points.
     *
     * With $requireArea only a GPS position inside the area counts (automatic check-in).
     *
     * @return string how presence was proven: gps | qr | field_work
     */
    private function assertAtWork(User $user, WorkLocation $location, array $position, array $proof, string $action, CarbonInterface $now, bool $requireArea = false): string
    {
        if (config('attendance.block_mock_location') && $position['is_mocked']) {
            throw new AttendanceException('Fake location detected. Turn off any fake GPS app and try again.', 'mock_location', 403);
        }

        if (! $requireArea && ! empty($proof['qr_code'])) {
            $qrLocation = $this->kiosk->verify($proof['qr_code']);
            if (! $qrLocation || $qrLocation->id !== $location->id) {
                throw new AttendanceException('This QR code is not valid or has expired. Scan the code on the kiosk again.', 'invalid_qr');
            }

            return 'qr';
        }

        $fieldWork = $requireArea ? null : EmployeeRequest::outsideAllowed($user, $now);
        if ($fieldWork?->type === EmployeeRequest::TYPE_FIELD_WORK) {
            return 'field_work';
        }

        $max = config('attendance.max_gps_accuracy');
        if ($position['accuracy'] !== null && $position['accuracy'] > $max) {
            throw new AttendanceException("Your GPS signal is weak (±{$position['accuracy']} m). Move near a window or outside and try again.", 'low_accuracy');
        }

        $outside = $this->geo->distanceOutside($location, $position['latitude'], $position['longitude']);
        if ($outside > 0) {
            throw new AttendanceException(
                sprintf('You are %d m outside %s. You can only %s inside the work area.', round($outside), $location->name, $action),
                'outside_area',
            );
        }

        if ($location->require_wifi && $location->bssids() !== []) {
            $bssid = strtolower(trim((string) ($proof['wifi_bssid'] ?? '')));
            if (! in_array($bssid, $location->bssids(), true)) {
                throw new AttendanceException('Connect to the office Wi-Fi to '.$action.'.', 'wrong_wifi');
            }
        }

        return 'gps';
    }
}
