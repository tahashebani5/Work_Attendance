<?php

namespace App\Support;

use App\Models\User;

/**
 * A server time signed for one user. The app keeps the latest one with the phone's time-since-boot,
 * so an offline action after a reboot-free gap can be dated from it (see OfflineClock).
 */
class ServerClock
{
    /** @return array{server_time: string, token: string} */
    public static function stamp(User $user): array
    {
        $time = now()->toIso8601String();

        return ['server_time' => $time, 'token' => self::sign($time, $user->id)];
    }

    public static function sign(string $serverTime, int $userId): string
    {
        return hash_hmac('sha256', $serverTime.'|'.$userId, config('app.key'));
    }

    public static function valid(?string $serverTime, ?string $token, int $userId): bool
    {
        return $serverTime !== null && $token !== null && hash_equals(self::sign($serverTime, $userId), $token);
    }
}
