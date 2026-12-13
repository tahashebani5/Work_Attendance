<?php

namespace App\Services;

use App\Models\EmployeeRequest;
use App\Models\Holiday;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

/**
 * What a day is for an employee: a working day (with its shift and area), a holiday,
 * a day on approved leave, or a day off.
 */
class WorkCalendar
{
    public const WORK = 'work';

    public const HOLIDAY = 'holiday';

    public const LEAVE = 'leave';

    public const DAY_OFF = 'day_off';

    /**
     * @return array{status: string, shift: \App\Models\Shift|null, location: \App\Models\WorkLocation|null, holiday: string|null, leave: EmployeeRequest|null}
     */
    public function day(User $user, CarbonInterface $date, ?Collection $holidays = null, ?Collection $leaves = null): array
    {
        $key = $date->toDateString();
        $schedule = $user->scheduleOn($date);
        $holiday = $holidays !== null ? $holidays->get($key) : Holiday::covering($date)?->name;
        $leave = $leaves !== null
            ? $leaves->first(fn (EmployeeRequest $r) => $r->starts_on->toDateString() <= $key && $r->ends_on->toDateString() >= $key)
            : EmployeeRequest::leaveOn($user, $date);

        $status = match (true) {
            ! $schedule['shift'] || ! $schedule['shift']->worksOn($date) => self::DAY_OFF,
            $holiday !== null => self::HOLIDAY,
            $leave !== null => self::LEAVE,
            default => self::WORK,
        };

        return $schedule + ['status' => $status, 'holiday' => $holiday, 'leave' => $leave];
    }

    /** Every day from $from to $to (inclusive), keyed 'Y-m-d'. */
    public function days(User $user, CarbonInterface $from, CarbonInterface $to): Collection
    {
        $holidays = Holiday::datesBetween($from, $to);
        $leaves = $user->employeeRequests()->approved()->where('type', EmployeeRequest::TYPE_LEAVE)
            ->whereDate('starts_on', '<=', $to->toDateString())->whereDate('ends_on', '>=', $from->toDateString())->get();
        $user->loadMissing('shiftAssignments.shift', 'shiftAssignments.workLocation', 'shift', 'workLocation');

        $days = collect();
        foreach (CarbonPeriod::create($from->toDateString(), $to->toDateString()) as $day) {
            $days[$day->toDateString()] = $this->day($user, CarbonImmutable::parse($day), $holidays, $leaves);
        }

        return $days;
    }

    /** Working days (shift days that are not holidays) between two dates: what a leave request costs. */
    public function workingDaysBetween(User $user, CarbonInterface $from, CarbonInterface $to): int
    {
        $holidays = Holiday::datesBetween($from, $to);
        $user->loadMissing('shiftAssignments.shift', 'shift');
        $count = 0;
        foreach (CarbonPeriod::create($from->toDateString(), $to->toDateString()) as $day) {
            $shift = $user->scheduleOn($day)['shift'];
            if ($shift && $shift->worksOn($day) && ! $holidays->has($day->toDateString())) {
                $count++;
            }
        }

        return $count;
    }
}
