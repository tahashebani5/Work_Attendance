<?php

namespace App\Console\Commands;

use App\Models\AppNotification;
use App\Models\Attendance;
use App\Models\User;
use App\Services\PushNotifier;
use App\Services\WorkCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class SendReminders extends Command
{
    protected $signature = 'attendance:reminders';

    protected $description = 'Remind employees before their shift starts, and when they forget to check out';

    public function handle(PushNotifier $push, WorkCalendar $calendar): int
    {
        $now = CarbonImmutable::now();
        $today = $now->startOfDay();
        $sent = 0;

        // 1) "Your shift starts in 15 minutes" — working today, not checked in yet.
        $before = config('attendance.shift_reminder_minutes');
        User::employees()->where('is_active', true)
            ->whereDoesntHave('attendances', fn ($q) => $q->whereDate('work_date', $today))
            ->with('shift', 'workLocation', 'shiftAssignments.shift', 'shiftAssignments.workLocation')
            ->get()
            ->each(function (User $user) use ($calendar, $today, $now, $before, $push, &$sent) {
                $day = $calendar->day($user, $today);
                if ($day['status'] !== WorkCalendar::WORK) {
                    return;
                }
                $start = $day['shift']->startsAt($today);
                if ($now->lt($start->subMinutes($before)) || $now->gte($start) || $this->alreadySent($user, 'shift_reminder', $today)) {
                    return;
                }
                $minutes = max(1, (int) ceil($now->diffInMinutes($start)));
                $push->toUser($user, 'Your shift starts soon', "Your shift starts at {$start->format('H:i')}. Don't forget to check in.",
                    ['type' => 'shift_reminder', 'minutes' => $minutes, 'time' => $start->format('H:i')]);
                $sent++;
            });

        // 2) "You are still checked in" — shift ended a while ago.
        $after = config('attendance.checkout_reminder_minutes');
        Attendance::open()->with('shift', 'user')->get()->each(function (Attendance $attendance) use ($now, $after, $push, &$sent) {
            if (! $attendance->shift || ! $attendance->user) {
                return;
            }
            $end = $attendance->shift->endsAt(CarbonImmutable::parse($attendance->work_date));
            if ($now->lt($end->addMinutes($after)) || $this->alreadySent($attendance->user, 'checkout_reminder', CarbonImmutable::parse($attendance->work_date))) {
                return;
            }
            $push->toUser($attendance->user, 'You are still checked in', "Your shift ended at {$end->format('H:i')}. Check out if you have finished.",
                ['type' => 'checkout_reminder', 'time' => $end->format('H:i')]);
            $sent++;
        });

        $this->info("Reminders sent: {$sent}");

        return self::SUCCESS;
    }

    private function alreadySent(User $user, string $type, CarbonImmutable $day): bool
    {
        return AppNotification::where('user_id', $user->id)->where('type', $type)->where('created_at', '>=', $day)->exists();
    }
}
