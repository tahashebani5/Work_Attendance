<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEmployee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Attendance extends Model
{
    use BelongsToEmployee;

    protected $fillable = [
        'user_id', 'work_location_id', 'shift_id', 'work_date',
        'check_in_at', 'check_in_lat', 'check_in_lng', 'check_in_accuracy', 'check_in_selfie', 'check_in_photo_kind', 'check_in_method', 'check_in_offline', 'check_in_by', 'check_in_face_score',
        'check_out_at', 'check_out_lat', 'check_out_lng', 'check_out_accuracy', 'check_out_selfie', 'check_out_photo_kind', 'check_out_method', 'check_out_offline', 'check_out_by', 'auto_checked_out', 'check_out_missing', 'early_leave_minutes',
        'status', 'late_minutes', 'worked_minutes', 'outside_minutes', 'overtime_minutes', 'corrected',
        'next_selfie_at', 'last_ping_at', 'signal_lost_at',
    ];

    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'check_in_at' => 'datetime',
            'check_out_at' => 'datetime',
            'next_selfie_at' => 'datetime',
            'last_ping_at' => 'datetime',
            'signal_lost_at' => 'datetime',
            'check_in_lat' => 'float',
            'check_in_lng' => 'float',
            'check_out_lat' => 'float',
            'check_out_lng' => 'float',
            'auto_checked_out' => 'boolean',
            'check_out_missing' => 'boolean',
            'check_in_offline' => 'boolean',
            'check_out_offline' => 'boolean',
            'corrected' => 'boolean',
            'check_in_face_score' => 'float',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function offlineSubmissions(): HasMany
    {
        return $this->hasMany(OfflineSubmission::class);
    }

    /** The admin who checked the employee in on their behalf. */
    public function checkInBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'check_in_by');
    }

    /** The admin who checked the employee out on their behalf. */
    public function checkOutBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'check_out_by');
    }

    public function workLocation(): BelongsTo
    {
        return $this->belongsTo(WorkLocation::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function pings(): HasMany
    {
        return $this->hasMany(LocationPing::class);
    }

    public function areaExits(): HasMany
    {
        return $this->hasMany(AreaExit::class);
    }

    /** Every check-in and check-out recorded for this day, including superseded ones. */
    public function events(): HasMany
    {
        return $this->hasMany(AttendanceEvent::class);
    }

    /** The newest event of the type that no other event supersedes: the one that counts. */
    public function currentEvent(string $type): ?AttendanceEvent
    {
        return $this->events()
            ->where('type', $type)
            ->whereNotIn('id', AttendanceEvent::query()->whereNotNull('supersedes_id')->select('supersedes_id'))
            ->latest('id')
            ->first();
    }

    public function selfieRequests(): HasMany
    {
        return $this->hasMany(SelfieRequest::class);
    }

    /** Checked in and not checked out yet (a day marked "check-out not recorded" is not open any more). */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('check_out_at')->where('check_out_missing', false);
    }

    /** Days marked "check-out not recorded", waiting for an admin. */
    public function scopeMissingCheckOut(Builder $query): Builder
    {
        return $query->where('check_out_missing', true);
    }

    public function isOpen(): bool
    {
        return $this->check_out_at === null && ! $this->check_out_missing;
    }
}
