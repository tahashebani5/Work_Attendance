<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * One employee's month: every day with what happened, and the totals used by the monthly report,
 * the employee's stats screen and the monthly PDF.
 */
class MonthlySummary
{
    public function __construct(private WorkCalendar $calendar) {}

    /**
     * @return array{month: string, totals: array<string, int|float|null>, days: list<array<string, mixed>>}
     */
    public function forUser(User $user, CarbonImmutable $month): array
    {
        $from = $month->startOfMonth();
        $to = $month->endOfMonth();
        $now = CarbonImmutable::now();

        $attendances = $user->attendances()
            ->withCount([
                'selfieRequests as selfies_missed' => fn ($q) => $q->where('status', 'missed'),
                'areaExits as exits',
            ])
            ->whereDate('work_date', '>=', $from->toDateString())->whereDate('work_date', '<=', $to->toDateString())
            ->get()
            ->keyBy(fn (Attendance $a) => $a->work_date->toDateString());

        $days = [];
        $t = array_fill_keys(['scheduled', 'present', 'late_days', 'late_minutes', 'absent', 'leave_days', 'holidays',
            'worked_minutes', 'overtime_minutes', 'early_leave_minutes', 'missing_check_outs', 'outside_minutes', 'selfies_missed', 'exits', 'on_time_streak'], 0);
        $streak = 0;

        foreach ($this->calendar->days($user, $from, $to) as $date => $info) {
            $day = CarbonImmutable::parse($date);
            $a = $attendances->get($date);
            $status = $info['status'];

            if ($a) {
                $status = $a->status === 'late' ? 'late' : 'present';
            } elseif ($status === WorkCalendar::WORK) {
                $start = $info['shift']->startsAt($day)->addMinutes($info['shift']->grace_minutes);
                $status = $now->gt($start) ? 'absent' : 'upcoming';
            }

            if ($info['status'] === WorkCalendar::WORK && $day->lte($now)) {
                $t['scheduled']++;
            }
            match ($status) {
                'present', 'late' => $t['present']++,
                'absent' => $t['absent']++,
                WorkCalendar::LEAVE => $t['leave_days']++,
                WorkCalendar::HOLIDAY => $t['holidays']++,
                default => null,
            };
            if ($a) {
                $t['late_days'] += $a->status === 'late' ? 1 : 0;
                $t['late_minutes'] += $a->late_minutes;
                $t['worked_minutes'] += (int) $a->worked_minutes;
                $t['overtime_minutes'] += (int) $a->overtime_minutes;
                $t['early_leave_minutes'] += (int) $a->early_leave_minutes;
                $t['missing_check_outs'] += $a->check_out_missing ? 1 : 0;
                $t['outside_minutes'] += $a->outside_minutes;
                $t['selfies_missed'] += $a->selfies_missed;
                $t['exits'] += $a->exits;
            }
            if ($status === 'present') {
                $streak++;
                $t['on_time_streak'] = max($t['on_time_streak'], $streak);
            } elseif (in_array($status, ['late', 'absent'], true)) {
                $streak = 0;
            }

            $days[] = [
                'date' => $date,
                'status' => $status, // present | late | absent | upcoming | leave | holiday | day_off
                'holiday' => $info['holiday'],
                'leave_type' => $info['leave']?->leave_type,
                'check_in' => $a?->check_in_at?->format('H:i'),
                'check_out' => $a?->check_out_at?->format('H:i'),
                'late_minutes' => $a?->late_minutes ?? 0,
                'worked_minutes' => $a?->worked_minutes,
                'overtime_minutes' => $a?->overtime_minutes ?? 0,
                'outside_minutes' => $a?->outside_minutes ?? 0,
            ];
        }

        $t['attendance_rate'] = $t['scheduled'] ? round(($t['scheduled'] - $t['absent']) / $t['scheduled'] * 100) : null;
        $t['on_time_rate'] = $t['present'] ? round(($t['present'] - $t['late_days']) / $t['present'] * 100) : null;

        return ['month' => $month->format('Y-m'), 'totals' => $t, 'days' => $days];
    }
}
