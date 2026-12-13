<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\OfflineSubmission;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Check-ins and check-outs made without internet, sent when the phone is back online.
 * The server dates them (OfflineClock), re-checks the position against the area of that day, and then
 * applies them, refuses them, or sends them to an admin when something can't be proven.
 */
class OfflineSyncService
{
    /** Shift-window refusals: the action could never have been accepted at that time. */
    private const WINDOW_CODES = ['too_early', 'shift_ended', 'not_work_day'];

    public function __construct(
        private OfflineClock $clock,
        private AttendanceService $attendance,
        private GeoService $geo,
        private SelfieService $selfies,
        private PushNotifier $push,
    ) {}

    /**
     * @param  array{client_request_id: string, type: string, method?: string|null, latitude: float, longitude: float, accuracy: float|null, is_mocked: bool, clock: array}  $data
     */
    public function sync(User $user, ?Device $device, array $data, ?UploadedFile $photo, CarbonImmutable $receivedAt): OfflineSubmission
    {
        // 1. A resend returns what the first send decided.
        if ($existing = $this->existing($user, $data['client_request_id'])) {
            return $existing;
        }

        $time = $this->clock->resolve($data['clock'], $receivedAt, $user->id);
        $position = ['latitude' => (float) $data['latitude'], 'longitude' => (float) $data['longitude'], 'accuracy' => $data['accuracy'], 'is_mocked' => (bool) $data['is_mocked']];

        try {
            return DB::transaction(function () use ($user, $device, $data, $photo, $time, $position, $receivedAt) {
                $submission = new OfflineSubmission([
                    'user_id' => $user->id,
                    'device_id' => $device?->id,
                    'client_request_id' => $data['client_request_id'],
                    'type' => $data['type'],
                    'method' => ($data['method'] ?? null) === 'auto' ? 'auto' : 'gps',
                    'position' => $position,
                    'photo' => $photo ? $this->selfies->storePhoto($photo, $user->id, 'offline') : null,
                    // The server decides, as online: an "office" label would skip the face check of a selfie.
                    'photo_kind' => $photo ? $user->checkInPhotoKind() : null,
                    'clock' => $data['clock'],
                    'resolved_at' => $time['at'],
                    'time_source' => $time['source'],
                    'phone_clock_offset_seconds' => $time['phone_offset'],
                    'gps_offset_seconds' => $time['gps_offset'],
                    'gps_at' => $time['gps_at'],
                    'flags' => $time['flags'],
                    'notes' => $time['notes'],
                    'status' => OfflineSubmission::STATUS_PENDING,
                ]);

                $this->decide($submission, $user, $position, $receivedAt);
                $submission->save();
                $this->notify($submission, $user);

                return $submission;
            });
        } catch (UniqueConstraintViolationException $e) {
            return $this->existing($user, $data['client_request_id']) ?? throw $e;
        }
    }

    /** Apply an item from the review page at the time the admin confirmed. */
    public function approve(OfflineSubmission $submission, User $admin, string $reason, CarbonImmutable $at): OfflineSubmission
    {
        if ($submission->status !== OfflineSubmission::STATUS_PENDING) {
            throw new AttendanceException('This item was already decided.', 'already_decided');
        }

        return DB::transaction(function () use ($submission, $admin, $reason, $at) {
            $attendance = $this->apply($submission, $submission->user, $at, [
                'actor_id' => $admin->id,
                'reason' => $reason,
                'enforce_window' => false,
            ]);

            $submission->update([
                'status' => OfflineSubmission::STATUS_APPLIED,
                'attendance_id' => $attendance->id,
                'resolved_at' => $at,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'review_note' => $reason,
            ]);

            AuditLog::record('offline_approved', $submission, [
                'type' => $submission->type,
                'at' => $at->format('Y-m-d H:i'),
                'flags' => $submission->flags,
            ], $submission->user->name.' · '.$at->toDateString(), $reason);

            return $submission;
        });
    }

    public function reject(OfflineSubmission $submission, User $admin, string $reason): OfflineSubmission
    {
        if ($submission->status !== OfflineSubmission::STATUS_PENDING) {
            throw new AttendanceException('This item was already decided.', 'already_decided');
        }

        DB::transaction(function () use ($submission, $admin, $reason) {
            $submission->update([
                'status' => OfflineSubmission::STATUS_REJECTED,
                'reject_code' => 'admin_rejected',
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'review_note' => $reason,
            ]);

            AuditLog::record('offline_rejected', $submission, ['type' => $submission->type, 'flags' => $submission->flags],
                $submission->user->name, $reason);
        });

        $this->push->toUser($submission->user, 'Offline '.$this->label($submission).' refused',
            "Your offline {$this->label($submission)} of {$this->when($submission)} was refused: {$reason}",
            ['type' => 'offline_rejected', 'submission_id' => $submission->id]);

        return $submission;
    }

    /** Steps 3–5 of the decision: refuse, send to review, or apply. */
    private function decide(OfflineSubmission $s, User $user, array $position, CarbonImmutable $receivedAt): void
    {
        // 3. Refusals: the same location and photo rules as online.
        $day = ($s->resolved_at ?? $s->gps_at ?? $receivedAt)->copy();
        $refusal = $this->refusal($s, $user, $position, CarbonImmutable::parse($day));
        if ($refusal) {
            $s->status = OfflineSubmission::STATUS_REJECTED;
            $s->reject_code = $refusal;

            return;
        }

        // 4. Review: the time can't be proven, offline is off, or the item doesn't fit the day's records.
        $flags = $s->flags;
        if (! Setting::offlineAllowed()) {
            $flags[] = 'offline_disabled';
        }
        // An automatic check-in takes no photo: outside automatic mode it would skip the photo rule.
        if ($s->method === 'auto' && Setting::attendanceMode() !== 'auto') {
            $flags[] = 'auto_mode_off';
        }
        if ($s->resolved_at && $this->conflicts($s, $user, CarbonImmutable::parse($s->resolved_at))) {
            $flags[] = 'conflict';
        }
        $s->flags = array_values(array_unique($flags));
        if (array_intersect($s->flags, OfflineSubmission::BLOCKING) !== []) {
            return; // stays pending_review
        }

        // 5. Apply at the computed time.
        try {
            $attendance = $this->apply($s, $user, CarbonImmutable::parse($s->resolved_at), ['device_id' => $s->device_id]);
            $s->status = OfflineSubmission::STATUS_APPLIED;
            $s->attendance_id = $attendance->id;
        } catch (AttendanceException $e) {
            if (in_array($e->errorCode, self::WINDOW_CODES, true)) {
                $s->status = OfflineSubmission::STATUS_REJECTED;
                $s->reject_code = $e->errorCode;
            } else {
                $s->flags = array_values(array_unique([...$s->flags, 'conflict']));
            }
        }
    }

    private function refusal(OfflineSubmission $s, User $user, array $position, CarbonImmutable $day): ?string
    {
        if (config('attendance.block_mock_location') && $position['is_mocked']) {
            return 'mock_location';
        }

        if ($position['accuracy'] !== null && $position['accuracy'] > config('attendance.max_gps_accuracy')) {
            return 'low_accuracy';
        }

        $location = $user->scheduleOn($day->startOfDay())['location'];
        if (! $location || ! $location->is_active) {
            return 'no_location';
        }

        if ($this->geo->distanceOutside($location, $position['latitude'], $position['longitude']) > 0) {
            return 'outside_area';
        }

        if ($s->type === 'check_in' && $s->method !== 'auto' && ! $s->photo && $user->checkInPhotoRule() !== null) {
            return 'photo_required';
        }

        return null;
    }

    private function conflicts(OfflineSubmission $s, User $user, CarbonImmutable $at): bool
    {
        if ($s->type === 'check_in') {
            return $user->attendances()->whereDate('work_date', $at->startOfDay())->exists();
        }

        return $this->dayToClose($user, $at) === null;
    }

    /** The day an offline check-out belongs to: the latest one without a check-out that began before it. */
    private function dayToClose(User $user, CarbonImmutable $at): ?Attendance
    {
        return $user->attendances()->whereNull('check_out_at')->where('check_in_at', '<=', $at)->latest('check_in_at')->first();
    }

    private function apply(OfflineSubmission $s, User $user, CarbonImmutable $at, array $meta): Attendance
    {
        $meta += ['offline' => true, 'photo_kind' => $s->photo_kind];
        $position = $s->position;

        if ($s->type === 'check_in') {
            return $this->attendance->recordCheckIn($user, $at, $position, $s->photo, $s->method, $meta);
        }

        $day = $this->dayToClose($user, $at)
            ?? throw new AttendanceException('There is no open day for this check-out.', 'not_checked_in');

        return $this->attendance->recordCheckOut($day, $at, $position, $s->photo, $s->method, $meta);
    }

    private function notify(OfflineSubmission $s, User $user): void
    {
        if ($s->status === OfflineSubmission::STATUS_REJECTED) {
            $this->push->toUser($user, 'Offline '.$this->label($s).' refused',
                "Your offline {$this->label($s)} of {$this->when($s)} was refused: ".$this->reasonText($s->reject_code),
                ['type' => 'offline_rejected', 'submission_id' => $s->id, 'code' => $s->reject_code]);
        }

        if ($s->status === OfflineSubmission::STATUS_PENDING) {
            User::where('role', User::ROLE_ADMIN)->where('is_active', true)->get()
                ->each(fn (User $admin) => $this->push->toUser($admin, 'Offline '.$this->label($s).' needs review',
                    "{$user->name}: offline {$this->label($s)} of {$this->when($s)} needs review.",
                    ['type' => 'offline_review', 'submission_id' => $s->id]));
        }
    }

    private function label(OfflineSubmission $s): string
    {
        return $s->type === 'check_in' ? 'check-in' : 'check-out';
    }

    private function when(OfflineSubmission $s): string
    {
        return $s->suggestedTime()?->format('Y-m-d H:i') ?? 'unknown time';
    }

    private function reasonText(?string $code): string
    {
        return match ($code) {
            'mock_location' => 'a fake location was detected',
            'low_accuracy' => 'the GPS signal was too weak',
            'outside_area' => 'the position was outside the work area',
            'no_location' => 'no work area was assigned for that day',
            'photo_required' => 'a photo is required',
            'too_early' => 'it was too early for your shift',
            'shift_ended' => 'your shift had already ended',
            'not_work_day' => 'it was not a working day in your shift',
            default => (string) $code,
        };
    }

    private function existing(User $user, string $requestId): ?OfflineSubmission
    {
        return OfflineSubmission::where('user_id', $user->id)->where('client_request_id', $requestId)->first();
    }
}
