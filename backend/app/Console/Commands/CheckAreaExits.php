<?php

namespace App\Console\Commands;

use App\Models\AreaExit;
use App\Models\Attendance;
use App\Services\PushNotifier;
use Illuminate\Console\Command;

class CheckAreaExits extends Command
{
    protected $signature = 'attendance:exits';

    protected $description = 'Remind employees outside the area, escalate long exits, flag lost signals';

    public function handle(PushNotifier $push): int
    {
        // 1) Reminder: still outside with no reason.
        AreaExit::query()
            ->ongoing()
            ->whereNull('reason')
            ->whereNull('reminded_at')
            ->where('exited_at', '<=', now()->subMinutes(config('attendance.exit_reminder_minutes')))
            ->with('user')
            ->get()->each(function (AreaExit $exit) use ($push) {
                $push->toUser($exit->user, 'Reminder: you are outside the work area',
                    'Go back to the work area or write your reason now. Your manager will be notified soon.',
                    ['type' => 'area_exit_reminder', 'area_exit_id' => $exit->id]);
                $exit->update(['reminded_at' => now()]);
            });

        // 2) Escalate: outside for too long with no reason → alert on the admin dashboard and on the manager's phone.
        AreaExit::query()
            ->ongoing()
            ->whereNull('reason')
            ->whereNull('escalated_at')
            ->where('exited_at', '<=', now()->subMinutes(config('attendance.exit_escalate_minutes')))
            ->with('user.department')
            ->get()->each(function (AreaExit $exit) use ($push) {
                $exit->update(['escalated_at' => now()]);
                foreach ($exit->user->managers() as $manager) {
                    $minutes = $exit->minutesOutside();
                    $push->toUser($manager, "{$exit->user->name} is outside the work area",
                        "Outside for {$minutes} minutes with no reason.",
                        ['type' => 'team_exit', 'employee' => $exit->user->name, 'minutes' => $minutes, 'area_exit_id' => $exit->id]);
                }
            });

        // 3) Signal lost: checked in but the phone stopped reporting its location.
        Attendance::query()
            ->open()
            ->whereNull('signal_lost_at')
            ->where('last_ping_at', '<=', now()->subMinutes(config('attendance.signal_lost_minutes')))
            ->whereHas('user', fn ($q) => $q->where('tracking_exempt', false))
            ->with('user')
            ->get()->each(function (Attendance $attendance) use ($push) {
                $attendance->update(['signal_lost_at' => now()]);
                $push->toUser($attendance->user, 'Location not received',
                    'Please open the attendance app and keep location turned on.',
                    ['type' => 'signal_lost']);
            });

        return self::SUCCESS;
    }
}
