<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEmployee;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Leave, short permission, field work or attendance correction asked by an employee. */
class EmployeeRequest extends Model
{
    use BelongsToEmployee;

    public const TYPE_LEAVE = 'leave';

    public const TYPE_PERMISSION = 'permission';   // leave the area for a few hours

    public const TYPE_FIELD_WORK = 'field_work';   // work outside the area (client visit…)

    public const TYPE_CORRECTION = 'correction';   // fix the check-in / check-out of a day

    public const TYPES = [self::TYPE_LEAVE, self::TYPE_PERMISSION, self::TYPE_FIELD_WORK, self::TYPE_CORRECTION];

    public const LEAVE_TYPES = ['annual', 'sick', 'emergency', 'unpaid'];

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'user_id', 'type', 'leave_type', 'starts_on', 'ends_on', 'start_time', 'end_time', 'place', 'reason',
        'attachment_path', 'days', 'status', 'reviewed_by', 'reviewed_at', 'review_note',
    ];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'reviewed_at' => 'datetime',
            'days' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_APPROVED);
    }

    public function scopeCovering(Builder $query, CarbonInterface $date): Builder
    {
        $day = $date->toDateString();

        return $query->whereDate('starts_on', '<=', $day)->whereDate('ends_on', '>=', $day);
    }

    public function isWholeDay(): bool
    {
        return $this->start_time === null || $this->end_time === null;
    }

    /** Is this approved permission / field work in force at this moment? */
    public function coversMoment(CarbonInterface $at): bool
    {
        if ($at->toDateString() < $this->starts_on->toDateString() || $at->toDateString() > $this->ends_on->toDateString()) {
            return false;
        }
        if ($this->isWholeDay()) {
            return true;
        }
        $time = $at->format('H:i:s');

        return $time >= $this->normalTime($this->start_time) && $time <= $this->normalTime($this->end_time);
    }

    private function normalTime(string $time): string
    {
        return strlen($time) === 5 ? $time.':00' : $time;
    }

    /** Approved permission or field work that excuses the employee from being in the area right now. */
    public static function outsideAllowed(User $user, CarbonInterface $at): ?self
    {
        return self::query()
            ->where('user_id', $user->id)
            ->approved()
            ->whereIn('type', [self::TYPE_PERMISSION, self::TYPE_FIELD_WORK])
            ->covering($at)
            ->get()
            ->first(fn (self $r) => $r->coversMoment($at));
    }

    /** Approved leave covering a day. */
    public static function leaveOn(User $user, CarbonInterface $date): ?self
    {
        return self::query()->where('user_id', $user->id)->approved()->where('type', self::TYPE_LEAVE)->covering($date)->first();
    }

    /** Annual leave days already approved (or still pending) in a year. */
    public static function annualDaysUsed(User $user, int $year, bool $includePending = false): int
    {
        return (int) self::query()
            ->where('user_id', $user->id)
            ->where('type', self::TYPE_LEAVE)
            ->where('leave_type', 'annual')
            ->whereIn('status', $includePending ? [self::STATUS_APPROVED, self::STATUS_PENDING] : [self::STATUS_APPROVED])
            ->whereYear('starts_on', $year)
            ->sum('days');
    }
}
