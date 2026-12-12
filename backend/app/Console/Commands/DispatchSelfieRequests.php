<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use App\Models\SelfieRequest;
use App\Services\SelfieService;
use Illuminate\Console\Command;

class DispatchSelfieRequests extends Command
{
    protected $signature = 'attendance:selfies';

    protected $description = 'Send due selfie requests and mark expired ones as missed';

    public function handle(SelfieService $selfies): int
    {
        $missed = SelfieRequest::query()
            ->where('status', SelfieRequest::STATUS_PENDING)
            ->where('due_at', '<', now()->subMinute())
            ->update(['status' => SelfieRequest::STATUS_MISSED]);

        $sent = 0;

        Attendance::query()
            ->open()
            ->whereNotNull('next_selfie_at')
            ->where('next_selfie_at', '<=', now())
            ->with('user.selfiePolicy')
            ->get()->each(function (Attendance $attendance) use ($selfies, &$sent) {
                // Don't stack a new request on top of one that is still waiting.
                $waiting = $attendance->selfieRequests()->where('status', SelfieRequest::STATUS_PENDING)->exists();

                if ($waiting) {
                    $attendance->update(['next_selfie_at' => now()->addMinutes(2)]);

                    return;
                }

                $selfies->request($attendance);
                $sent++;
            });

        $this->info("Selfie requests sent: {$sent}, marked missed: {$missed}");

        return self::SUCCESS;
    }
}
