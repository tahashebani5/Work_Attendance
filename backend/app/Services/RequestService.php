<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\EmployeeRequest;
use App\Models\User;
use App\Support\EmployeeRequestLabels;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Creating, reviewing and cancelling employee requests, and what an approval changes. */
class RequestService
{
    public function __construct(
        private WorkCalendar $calendar,
        private PushNotifier $push,
        private AttendanceService $attendance,
    ) {}

    /** @param  array<string, mixed>  $data  validated input */
    public function create(User $user, array $data, ?UploadedFile $attachment): EmployeeRequest
    {
        $type = $data['type'];
        $from = CarbonImmutable::parse($data['starts_on']);
        $to = CarbonImmutable::parse($data['ends_on'] ?? $data['starts_on']);

        if ($type !== EmployeeRequest::TYPE_LEAVE) {
            $to = $from; // permission, field work and corrections are for one day
        }

        $days = 0;
        if ($type === EmployeeRequest::TYPE_LEAVE) {
            $days = $this->calendar->workingDaysBetween($user, $from, $to);
            if ($days === 0) {
                throw ValidationException::withMessages(['starts_on' => 'These dates have no working days (days off or holidays).']);
            }
            if (($data['leave_type'] ?? null) === 'annual') {
                $left = $this->annualBalance($user, $from->year)['left'];
                if ($days > $left) {
                    throw ValidationException::withMessages(['ends_on' => "You have {$left} days of annual leave left, this request needs {$days}."]);
                }
            }
            $overlap = $user->employeeRequests()->where('type', EmployeeRequest::TYPE_LEAVE)
                ->whereIn('status', [EmployeeRequest::STATUS_PENDING, EmployeeRequest::STATUS_APPROVED])
                ->whereDate('starts_on', '<=', $to->toDateString())->whereDate('ends_on', '>=', $from->toDateString())->exists();
            if ($overlap) {
                throw ValidationException::withMessages(['starts_on' => 'You already have a leave request for some of these days.']);
            }
        }

        if ($type === EmployeeRequest::TYPE_CORRECTION) {
            if ($from->isFuture()) {
                throw ValidationException::withMessages(['starts_on' => 'A correction can only be asked for today or a past day.']);
            }
            if (empty($data['start_time']) && empty($data['end_time'])) {
                throw ValidationException::withMessages(['start_time' => 'Give the correct check-in time, check-out time, or both.']);
            }
            if (empty($data['start_time']) && ! $user->attendances()->whereDate('work_date', $from)->exists()) {
                throw ValidationException::withMessages(['start_time' => 'You did not check in that day, so the check-in time is needed.']);
            }
        }

        if ($type === EmployeeRequest::TYPE_PERMISSION && (empty($data['start_time']) || empty($data['end_time']))) {
            throw ValidationException::withMessages(['start_time' => 'Give the time you leave and the time you come back.']);
        }

        $request = $user->employeeRequests()->create([
            'type' => $type,
            'leave_type' => $type === EmployeeRequest::TYPE_LEAVE ? $data['leave_type'] : null,
            'starts_on' => $from->toDateString(),
            'ends_on' => $to->toDateString(),
            'start_time' => $type === EmployeeRequest::TYPE_LEAVE ? null : ($data['start_time'] ?? null),
            'end_time' => $type === EmployeeRequest::TYPE_LEAVE ? null : ($data['end_time'] ?? null),
            'place' => $type === EmployeeRequest::TYPE_FIELD_WORK ? ($data['place'] ?? null) : null,
            'reason' => $data['reason'],
            'attachment_path' => $attachment ? $this->storeAttachment($attachment, $user) : null,
            'days' => $days,
            'status' => EmployeeRequest::STATUS_PENDING,
        ]);

        $label = EmployeeRequestLabels::type($request);
        foreach ($user->loadMissing('department')->managers() as $manager) {
            $this->push->toUser($manager, "New request from {$user->name}", "{$label}: {$request->starts_on->format('Y-m-d')}",
                ['type' => 'request_submitted', 'employee' => $user->name, 'request_type' => $request->type, 'leave_type' => $request->leave_type, 'request_id' => $request->id, 'date' => $request->starts_on->toDateString()]);
        }

        return $request;
    }

    public function review(EmployeeRequest $request, User $reviewer, string $decision, ?string $note): EmployeeRequest
    {
        if ($request->status !== EmployeeRequest::STATUS_PENDING) {
            throw ValidationException::withMessages(['decision' => 'This request was already handled.']);
        }

        if ($decision === EmployeeRequest::STATUS_APPROVED && $request->type === EmployeeRequest::TYPE_LEAVE && $request->leave_type === 'annual') {
            $b = $this->annualBalance($request->user, $request->starts_on->year);
            $left = $b['allowance'] - $b['used'] - ($b['pending'] - $request->days); // other pending requests still count
            if ($request->days > $left) {
                $left = max(0, $left);
                throw ValidationException::withMessages(['decision' => "Only {$left} days of annual leave are left for this employee."]);
            }
        }

        DB::transaction(function () use ($request, $reviewer, $decision, $note) {
            $request->update([
                'status' => $decision,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'review_note' => $note,
            ]);

            if ($decision === EmployeeRequest::STATUS_APPROVED && $request->type === EmployeeRequest::TYPE_CORRECTION) {
                $this->attendance->applyCorrection($request);
            }

            AuditLog::record($decision, $request, ['review_note' => $note], $request->user->name.' · '.EmployeeRequestLabels::type($request).' · '.$request->starts_on->toDateString());
        });

        $label = EmployeeRequestLabels::type($request);
        $this->push->toUser($request->user, $decision === 'approved' ? "Your request was approved" : "Your request was rejected",
            $note ?: "{$label}: {$request->starts_on->format('Y-m-d')}",
            ['type' => 'request_reviewed', 'decision' => $decision, 'note' => $note, 'request_id' => $request->id,
                'request_type' => $request->type, 'leave_type' => $request->leave_type, 'date' => $request->starts_on->toDateString()]);

        return $request;
    }

    public function cancel(EmployeeRequest $request): void
    {
        if ($request->status !== EmployeeRequest::STATUS_PENDING) {
            throw ValidationException::withMessages(['request' => 'Only a pending request can be cancelled.']);
        }

        $request->update(['status' => EmployeeRequest::STATUS_CANCELLED]);
    }

    /** @return array{allowance: int, used: int, pending: int, left: int} */
    public function annualBalance(User $user, int $year): array
    {
        $used = EmployeeRequest::annualDaysUsed($user, $year);
        $withPending = EmployeeRequest::annualDaysUsed($user, $year, includePending: true);
        $allowance = (int) $user->annual_leave_days;

        return ['allowance' => $allowance, 'used' => $used, 'pending' => $withPending - $used, 'left' => max(0, $allowance - $withPending)];
    }

    private function storeAttachment(UploadedFile $file, User $user): string
    {
        return $file->storeAs(
            'requests/'.$user->id,
            now()->format('Ymd_His').'_'.bin2hex(random_bytes(4)).'.'.($file->extension() ?: 'jpg'),
            config('attendance.selfie_disk'),
        );
    }

    public function attachmentResponse(EmployeeRequest $request)
    {
        $disk = Storage::disk(config('attendance.selfie_disk'));
        abort_unless($request->attachment_path && $disk->exists($request->attachment_path), 404);

        return $disk->response($request->attachment_path);
    }
}
