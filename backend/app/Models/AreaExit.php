<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEmployee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AreaExit extends Model
{
    use BelongsToEmployee;

    public const STATUS_OPEN = 'open';                     // outside now, no reason yet

    public const STATUS_PENDING_REVIEW = 'pending_review'; // reason written, waiting for admin

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'user_id', 'attendance_id', 'exited_at', 'exit_lat', 'exit_lng', 'returned_at', 'duration_minutes',
        'reason', 'reason_at', 'status', 'reviewed_by', 'reviewed_at', 'review_note', 'reminded_at', 'escalated_at',
    ];

    protected function casts(): array
    {
        return [
            'exited_at' => 'datetime',
            'returned_at' => 'datetime',
            'reason_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'reminded_at' => 'datetime',
            'escalated_at' => 'datetime',
            'exit_lat' => 'float',
            'exit_lng' => 'float',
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

    /** Employee is still outside the area. */
    public function scopeOngoing(Builder $query): Builder
    {
        return $query->whereNull('returned_at');
    }

    public function minutesOutside(): int
    {
        return (int) $this->exited_at->diffInMinutes($this->returned_at ?? now());
    }
}
