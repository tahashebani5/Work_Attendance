<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A check-in or check-out made without internet and sent later. */
class OfflineSubmission extends Model
{
    public const STATUS_APPLIED = 'applied';

    public const STATUS_PENDING = 'pending_review';

    public const STATUS_REJECTED = 'rejected';

    /** Flags that send the item to an admin instead of applying it. */
    public const BLOCKING = ['time_unverified', 'time_out_of_range', 'clock_mismatch', 'anchor_invalid', 'gps_time_mismatch', 'offline_disabled', 'auto_mode_off', 'conflict'];

    protected $fillable = [
        'user_id', 'device_id', 'client_request_id', 'type', 'method', 'position', 'photo', 'photo_kind', 'clock',
        'resolved_at', 'time_source', 'phone_clock_offset_seconds', 'gps_offset_seconds', 'gps_at', 'flags', 'notes',
        'status', 'reject_code', 'attendance_id', 'reviewed_by', 'reviewed_at', 'review_note',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'array',
            'clock' => 'array',
            'flags' => 'array',
            'notes' => 'array',
            'resolved_at' => 'datetime',
            'gps_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    /** The time an admin should start from: the computed one, else the GPS time, else the phone's own clock. */
    public function suggestedTime(): ?\Carbon\CarbonInterface
    {
        return $this->resolved_at ?? $this->gps_at ?? (isset($this->clock['device_wall_time'])
            ? \Carbon\CarbonImmutable::parse($this->clock['device_wall_time'])->setTimezone(config('app.timezone'))
            : null);
    }
}
