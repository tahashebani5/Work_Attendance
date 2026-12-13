<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use App\Services\AttendanceService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class MarkMissingCheckOuts extends Command
{
    protected $signature = 'attendance:missing-checkouts';

    protected $description = 'Mark days the employee forgot to check out of as "check-out not recorded" for admin review';

    public function handle(AttendanceService $service): int
    {
        $after = config('attendance.missing_check_out_after_minutes');
        $marked = 0;

        Attendance::query()->open()->with('shift')->get()->each(function (Attendance $attendance) use ($service, $after, &$marked) {
            $end = $attendance->shift
                ? $attendance->shift->endsAt(CarbonImmutable::parse($attendance->work_date))
                : CarbonImmutable::parse($attendance->work_date)->endOfDay();

            if (now()->gte($end->addMinutes($after))) {
                $service->markMissingCheckOut($attendance);
                $marked++;
            }
        });

        $this->info("Marked check-out not recorded: {$marked}");

        return self::SUCCESS;
    }
}
