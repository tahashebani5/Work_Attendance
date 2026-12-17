<?php

namespace App\Support;

use App\Models\Announcement;
use App\Models\AreaExit;
use App\Models\Attendance;
use App\Models\AttendanceEvent;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Device;
use App\Models\EmployeeRequest;
use App\Models\Holiday;
use App\Models\OfflineSubmission;
use App\Models\SelfiePolicy;
use App\Models\SelfieRequest;
use App\Models\Shift;
use App\Models\ShiftAssignment;
use App\Models\User;
use App\Models\WorkLocation;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Turns models into the plain JSON the admin dashboard (a separate web app) reads.
 * Times are ISO-8601 strings with the server's time zone; labels are left to the dashboard.
 */
class AdminPresenter
{
    public static function time(?CarbonInterface $at): ?string
    {
        return $at?->copy()->setTimezone(config('app.timezone'))->toIso8601String();
    }

    public static function date(?CarbonInterface $at): ?string
    {
        return $at?->toDateString();
    }

    /** Paginator → {data, meta}; each item goes through $map. */
    public static function page(LengthAwarePaginator $page, callable $map): array
    {
        return [
            'data' => collect($page->items())->map($map)->values()->all(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ];
    }

    public static function userBrief(?User $u): ?array
    {
        return $u ? [
            'id' => $u->id,
            'name' => $u->name,
            'employee_code' => $u->employee_code,
        ] : null;
    }

    public static function viewer(User $u): array
    {
        return [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'role' => $u->role,
            'is_admin' => $u->isAdmin(),
            'is_manager' => $u->isManager(),
            'departments' => $u->isAdmin() ? [] : $u->managedDepartments()->orderBy('name')->get(['id', 'name'])->toArray(),
        ];
    }

    public static function employee(User $u, bool $full = false): array
    {
        $data = [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'employee_code' => $u->employee_code,
            'phone' => $u->phone,
            'job_title' => $u->job_title,
            'is_active' => (bool) $u->is_active,
            'department' => $u->relationLoaded('department') && $u->department ? ['id' => $u->department->id, 'name' => $u->department->name] : null,
            'work_location' => $u->relationLoaded('workLocation') && $u->workLocation ? ['id' => $u->workLocation->id, 'name' => $u->workLocation->name] : null,
            'shift' => $u->relationLoaded('shift') && $u->shift ? self::shift($u->shift) : null,
            'selfie_policy' => $u->relationLoaded('selfiePolicy') && $u->selfiePolicy ? ['id' => $u->selfiePolicy->id, 'name' => $u->selfiePolicy->name] : null,
            'department_id' => $u->department_id,
            'work_location_id' => $u->work_location_id,
            'shift_id' => $u->shift_id,
            'selfie_policy_id' => $u->selfie_policy_id,
            'selfie_exempt' => (bool) $u->selfie_exempt,
            'tracking_exempt' => (bool) $u->tracking_exempt,
            'check_in_photo' => $u->check_in_photo,
            'check_in_photo_kind' => $u->check_in_photo_kind,
            'annual_leave_days' => (int) $u->annual_leave_days,
            'has_face_photo' => (bool) $u->face_photo_path,
            'face_photo_path' => $u->face_photo_path,
            'devices_count' => $u->relationLoaded('devices') ? $u->devices->count() : null,
            'pending_devices' => $u->relationLoaded('devices') ? $u->devices->where('is_approved', false)->count() : null,
        ];

        if ($full) {
            $data['devices'] = $u->relationLoaded('devices') ? $u->devices->sortByDesc('created_at')->values()->map(fn (Device $d) => self::device($d))->all() : [];
            $data['assignments'] = $u->relationLoaded('shiftAssignments')
                ? $u->shiftAssignments->sortByDesc('starts_on')->values()->map(fn (ShiftAssignment $a) => self::assignment($a))->all()
                : [];
            $data['created_at'] = self::time($u->created_at);
        }

        return $data;
    }

    public static function device(Device $d): array
    {
        return [
            'id' => $d->id,
            'user' => $d->relationLoaded('user') ? self::userBrief($d->user) : null,
            'device_uid' => $d->device_uid,
            'platform' => $d->platform,
            'model' => $d->model,
            'app_version' => $d->app_version,
            'is_approved' => (bool) $d->is_approved,
            'is_rooted' => (bool) $d->is_rooted,
            'is_emulator' => (bool) $d->is_emulator,
            'approved_at' => self::time($d->approved_at),
            'last_seen_at' => self::time($d->last_seen_at),
            'created_at' => self::time($d->created_at),
        ];
    }

    public static function assignment(ShiftAssignment $a): array
    {
        return [
            'id' => $a->id,
            'shift' => $a->shift ? ['id' => $a->shift->id, 'name' => $a->shift->name, 'label' => $a->shift->label()] : null,
            'work_location' => $a->workLocation ? ['id' => $a->workLocation->id, 'name' => $a->workLocation->name] : null,
            'starts_on' => self::date($a->starts_on),
            'ends_on' => self::date($a->ends_on),
            'note' => $a->note,
        ];
    }

    public static function shift(Shift $s): array
    {
        return [
            'id' => $s->id,
            'name' => $s->name,
            'start_time' => substr((string) $s->start_time, 0, 5),
            'end_time' => substr((string) $s->end_time, 0, 5),
            'grace_minutes' => (int) $s->grace_minutes,
            'work_days' => array_values(array_map('intval', $s->work_days ?? [])),
            'label' => $s->label(),
            'users_count' => $s->users_count ?? null,
        ];
    }

    public static function location(WorkLocation $l, bool $withSecret = false): array
    {
        $data = [
            'id' => $l->id,
            'name' => $l->name,
            'address' => $l->address,
            'latitude' => (float) $l->latitude,
            'longitude' => (float) $l->longitude,
            'radius_meters' => (int) $l->radius_meters,
            'polygon' => $l->polygon,
            'shape' => $l->hasPolygon() ? 'polygon' : 'circle',
            'wifi_bssids' => $l->bssids(),
            'require_wifi' => (bool) $l->require_wifi,
            'is_active' => (bool) $l->is_active,
            'users_count' => $l->users_count ?? null,
            'has_kiosk' => (bool) $l->kiosk_token,
        ];

        if ($withSecret) {
            $data['kiosk_url'] = $l->kiosk_token ? route('kiosk.show', $l->kiosk_token) : null;
        }

        return $data;
    }

    public static function policy(SelfiePolicy $p): array
    {
        return [
            'id' => $p->id,
            'name' => $p->name,
            'interval_minutes' => (int) $p->interval_minutes,
            'response_minutes' => (int) $p->response_minutes,
            'randomize' => (bool) $p->randomize,
            'is_default' => (bool) $p->is_default,
            'is_active' => (bool) $p->is_active,
            'users_count' => $p->users_count ?? null,
        ];
    }

    public static function department(Department $d): array
    {
        return [
            'id' => $d->id,
            'name' => $d->name,
            'manager' => $d->relationLoaded('manager') ? self::userBrief($d->manager) : null,
            'manager_id' => $d->manager_id,
            'users_count' => $d->users_count ?? null,
        ];
    }

    public static function holiday(Holiday $h): array
    {
        return [
            'id' => $h->id,
            'name' => $h->name,
            'starts_on' => self::date($h->starts_on),
            'ends_on' => self::date($h->ends_on),
            'days' => (int) $h->starts_on->diffInDays($h->ends_on) + 1,
        ];
    }

    public static function announcement(Announcement $a): array
    {
        return [
            'id' => $a->id,
            'title' => $a->title,
            'body' => $a->body,
            'work_location' => $a->workLocation ? ['id' => $a->workLocation->id, 'name' => $a->workLocation->name] : null,
            'sender' => self::userBrief($a->sender),
            'recipients_count' => (int) ($a->recipients_count ?? 0),
            'read_count' => (int) ($a->read_count ?? 0),
            'created_at' => self::time($a->created_at),
        ];
    }

    public static function attendance(Attendance $a, bool $full = false): array
    {
        $data = [
            'id' => $a->id,
            'user' => $a->relationLoaded('user') ? self::userBrief($a->user) : null,
            'work_location' => $a->relationLoaded('workLocation') && $a->workLocation ? ['id' => $a->workLocation->id, 'name' => $a->workLocation->name] : null,
            'work_date' => self::date($a->work_date),
            'check_in_at' => self::time($a->check_in_at),
            'check_out_at' => self::time($a->check_out_at),
            'check_in_method' => $a->check_in_method,
            'check_out_method' => $a->check_out_method,
            'check_in_offline' => (bool) $a->check_in_offline,
            'check_out_offline' => (bool) $a->check_out_offline,
            'check_in_by' => $a->relationLoaded('checkInBy') ? self::userBrief($a->checkInBy) : null,
            'check_out_by' => $a->relationLoaded('checkOutBy') ? self::userBrief($a->checkOutBy) : null,
            'status' => $a->status,
            'late_minutes' => (int) $a->late_minutes,
            'worked_minutes' => $a->worked_minutes !== null ? (int) $a->worked_minutes : null,
            'overtime_minutes' => (int) $a->overtime_minutes,
            'early_leave_minutes' => (int) $a->early_leave_minutes,
            'outside_minutes' => (int) $a->outside_minutes,
            'auto_checked_out' => (bool) $a->auto_checked_out,
            'check_out_missing' => (bool) $a->check_out_missing,
            'corrected' => (bool) $a->corrected,
            'signal_lost_at' => self::time($a->signal_lost_at),
            'exits_count' => $a->area_exits_count ?? null,
            'selfies_taken_count' => $a->selfies_taken_count ?? null,
            'selfies_missed_count' => $a->selfies_missed_count ?? null,
        ];

        if ($full) {
            $data += [
                'shift' => $a->shift ? self::shift($a->shift) : null,
                'check_in' => ['lat' => $a->check_in_lat, 'lng' => $a->check_in_lng, 'accuracy' => $a->check_in_accuracy, 'photo' => $a->check_in_selfie, 'photo_kind' => $a->check_in_photo_kind, 'face_score' => $a->check_in_face_score],
                'check_out' => ['lat' => $a->check_out_lat, 'lng' => $a->check_out_lng, 'accuracy' => $a->check_out_accuracy, 'photo' => $a->check_out_selfie, 'photo_kind' => $a->check_out_photo_kind],
                'location' => $a->workLocation ? self::location($a->workLocation) : null,
                'exits' => $a->areaExits->sortBy('exited_at')->values()->map(fn (AreaExit $x) => self::areaExit($x))->all(),
                'selfies' => $a->selfieRequests->sortBy('requested_at')->values()->map(fn (SelfieRequest $s) => self::selfie($s))->all(),
                'pings' => $a->pings->sortBy('recorded_at')->values()->map(fn ($p) => [
                    'lat' => (float) $p->latitude, 'lng' => (float) $p->longitude, 'inside' => (bool) $p->is_inside,
                    'distance' => (int) $p->distance_meters, 'source' => $p->source, 'at' => self::time($p->recorded_at),
                ])->all(),
                'events' => $a->events->sortBy('created_at')->values()->map(fn (AttendanceEvent $e) => [
                    'id' => $e->id,
                    'type' => $e->type,
                    'method' => $e->method,
                    'occurred_at' => self::time($e->occurred_at),
                    'created_at' => self::time($e->created_at),
                    'actor' => self::userBrief($e->actor),
                    'reason' => $e->reason,
                    'offline' => (bool) $e->offline,
                    'superseded' => $e->supersededBy !== null,
                ])->all(),
            ];
        }

        return $data;
    }

    public static function areaExit(AreaExit $x): array
    {
        return [
            'id' => $x->id,
            'user' => $x->relationLoaded('user') ? self::userBrief($x->user) : null,
            'work_location' => $x->relationLoaded('user') && $x->user?->relationLoaded('workLocation') && $x->user->workLocation ? $x->user->workLocation->name : null,
            'attendance_id' => $x->attendance_id,
            'exited_at' => self::time($x->exited_at),
            'returned_at' => self::time($x->returned_at),
            'minutes' => $x->duration_minutes ?? $x->minutesOutside(),
            'ongoing' => $x->returned_at === null,
            'lat' => $x->exit_lat,
            'lng' => $x->exit_lng,
            'reason' => $x->reason,
            'reason_at' => self::time($x->reason_at),
            'status' => $x->status,
            'reviewer' => $x->relationLoaded('reviewer') ? self::userBrief($x->reviewer) : null,
            'reviewed_at' => self::time($x->reviewed_at),
            'review_note' => $x->review_note,
            'escalated' => $x->escalated_at !== null,
        ];
    }

    public static function employeeRequest(EmployeeRequest $r, ?array $balance = null): array
    {
        return [
            'id' => $r->id,
            'user' => $r->relationLoaded('user') ? self::userBrief($r->user) + ['department' => $r->user?->department?->name] : null,
            'type' => $r->type,
            'leave_type' => $r->leave_type,
            'starts_on' => self::date($r->starts_on),
            'ends_on' => self::date($r->ends_on),
            'start_time' => $r->start_time ? substr($r->start_time, 0, 5) : null,
            'end_time' => $r->end_time ? substr($r->end_time, 0, 5) : null,
            'place' => $r->place,
            'reason' => $r->reason,
            'days' => (int) $r->days,
            'has_attachment' => (bool) $r->attachment_path,
            'status' => $r->status,
            'reviewer' => $r->relationLoaded('reviewer') ? self::userBrief($r->reviewer) : null,
            'reviewed_at' => self::time($r->reviewed_at),
            'review_note' => $r->review_note,
            'created_at' => self::time($r->created_at),
            'balance' => $balance,
        ];
    }

    public static function selfie(SelfieRequest $s): array
    {
        return [
            'id' => $s->id,
            'user' => $s->relationLoaded('user') ? self::userBrief($s->user) : null,
            'requested_at' => self::time($s->requested_at),
            'due_at' => self::time($s->due_at),
            'taken_at' => self::time($s->taken_at),
            'photo' => $s->photo_path,
            'status' => $s->status,
            'inside_area' => $s->inside_area,
            'liveness_passed' => $s->liveness_passed,
            'face_match_score' => $s->face_match_score,
            'face_ok' => $s->face_match_score === null ? null : $s->face_match_score >= config('attendance.face_match.threshold'),
        ];
    }

    public static function audit(AuditLog $l): array
    {
        return [
            'id' => $l->id,
            'seq' => $l->seq,
            'user' => $l->user ? self::userBrief($l->user) : null,
            'actor_name' => $l->actor_name,
            'action' => $l->action,
            'subject_type' => $l->subject_type ? class_basename($l->subject_type) : null,
            'subject_id' => $l->subject_id,
            'subject_label' => $l->subject_label,
            'changes' => $l->changes,
            'reason' => $l->reason,
            'ip' => $l->ip,
            'created_at' => self::time($l->created_at),
        ];
    }

    public static function offline(OfflineSubmission $o): array
    {
        return [
            'id' => $o->id,
            'user' => $o->relationLoaded('user') ? self::userBrief($o->user) : null,
            'type' => $o->type,
            'method' => $o->method,
            'position' => $o->position,
            'has_photo' => (bool) $o->photo,
            'photo' => $o->photo,
            'resolved_at' => self::time($o->resolved_at),
            'suggested_at' => self::time($o->suggestedTime()),
            'time_source' => $o->time_source,
            'phone_clock_offset_seconds' => $o->phone_clock_offset_seconds,
            'gps_offset_seconds' => $o->gps_offset_seconds,
            'gps_at' => self::time($o->gps_at),
            'flags' => $o->flags ?? [],
            'notes' => $o->notes ?? [],
            'status' => $o->status,
            'reject_code' => $o->reject_code,
            'reviewer' => $o->relationLoaded('reviewer') ? self::userBrief($o->reviewer) : null,
            'reviewed_at' => self::time($o->reviewed_at),
            'review_note' => $o->review_note,
            'created_at' => self::time($o->created_at),
        ];
    }
}
