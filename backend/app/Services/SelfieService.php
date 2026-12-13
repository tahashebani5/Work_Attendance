<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\SelfieRequest;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

class SelfieService
{
    public function __construct(private PushNotifier $push) {}

    /**
     * When the next selfie should be requested.
     * Random mode picks a moment inside the next interval, so employees can't predict it.
     */
    public function nextSelfieTime(Attendance $attendance, ?CarbonInterface $from = null): ?CarbonInterface
    {
        $policy = $attendance->user->effectiveSelfiePolicy();

        if ($policy === null) {
            return null;
        }

        $from = $from ?? now();
        $interval = max(5, $policy->interval_minutes);

        if (! $policy->randomize) {
            return $from->copy()->addMinutes($interval);
        }

        // Somewhere between 30% and 100% of the interval, so requests never come back-to-back.
        $seconds = random_int((int) ($interval * 60 * 0.3), $interval * 60);

        return $from->copy()->addSeconds($seconds);
    }

    /** Create a selfie request for an open attendance and notify the employee. */
    public function request(Attendance $attendance): SelfieRequest
    {
        $policy = $attendance->user->effectiveSelfiePolicy();
        $responseMinutes = $policy?->response_minutes ?? 5;

        $request = $attendance->selfieRequests()->create([
            'user_id' => $attendance->user_id,
            'requested_at' => now(),
            'due_at' => now()->addMinutes($responseMinutes),
            'status' => SelfieRequest::STATUS_PENDING,
        ]);

        $attendance->update(['next_selfie_at' => $this->nextSelfieTime($attendance)]);

        $this->push->toUser(
            $attendance->user,
            'Selfie required',
            "Please take your selfie within {$responseMinutes} minutes.",
            ['type' => 'selfie_request', 'selfie_request_id' => $request->id, 'minutes' => $responseMinutes, 'due_at' => $request->due_at->toIso8601String()],
        );

        return $request;
    }

    /** Store an uploaded photo on the private disk and return its path. */
    public function storePhoto(UploadedFile $file, int $userId, string $kind): string
    {
        $name = now()->format('His').'_'.$kind.'_'.Str::random(8).'.'.($file->extension() ?: 'jpg');

        return $file->storeAs(
            'selfies/'.$userId.'/'.now()->format('Y-m-d'),
            $name,
            config('attendance.selfie_disk'),
        );
    }
}
