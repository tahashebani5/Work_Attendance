<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/**
 * One check-in or check-out exactly as it was recorded. Events are never changed: a correction is a new
 * event that supersedes the old one, and the old one stays visible. The database refuses UPDATE and DELETE.
 */
class AttendanceEvent extends Model
{
    public const UPDATED_AT = null;

    public const TYPE_IN = 'check_in';

    public const TYPE_OUT = 'check_out';

    protected $fillable = [
        'attendance_id', 'user_id', 'type', 'method', 'occurred_at', 'latitude', 'longitude', 'accuracy',
        'selfie', 'photo_kind', 'device_id', 'actor_id', 'reason', 'supersedes_id', 'client_request_id', 'offline',
    ];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'offline' => 'boolean',
            'latitude' => 'float',
            'longitude' => 'float',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Attendance events cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Attendance events cannot be deleted.'));
    }

    /** Write a new event for the attendance (the attendance's user and the given fields). */
    public static function record(Attendance $attendance, string $type, array $data): self
    {
        return self::create($data + [
            'attendance_id' => $attendance->id,
            'user_id' => $attendance->user_id,
            'type' => $type,
        ]);
    }

    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_id');
    }

    public function supersededBy(): HasOne
    {
        return $this->hasOne(self::class, 'supersedes_id');
    }
}
