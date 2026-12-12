<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use App\Services\AttendanceService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class AutoCheckOut extends Command
{
    protected $signature = 'attendance:auto-checkout';

    protected $description = 'Close attendances the employee forgot to check out of';

    public function handle(AttendanceService $service): int
    {
        $after = config('attendance.auto_checkout_after_minutes');
        $closed = 0;

        Attendance::query()->open()->with('shift')->get()->each(function (Attendance $attendance) use ($service, $after, &$closed) {
            $end = $attendance->shift
                ? $attendance->shift->endsAt(CarbonImmutable::parse($attendance->work_date))
                : CarbonImmutable::parse($attendance->work_date)->endOfDay();

            if (now()->gte($end->addMinutes($after))) {
                $service->autoCheckOut($attendance);
                $closed++;
            }
        });

        $this->info("Auto checked out: {$closed}");

        return self::SUCCESS;
    }
}
