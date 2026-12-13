<?php

namespace App\Support;

/** Display names for how a check-in or check-out was recorded. */
class AttendanceLabels
{
    public static function method(?string $method): string
    {
        return match ($method) {
            'gps' => __('Location + photo'),
            'qr' => __('QR kiosk'),
            'field_work' => __('Field work'),
            'correction' => __('Corrected'),
            'on_behalf' => __('On behalf'),
            'auto' => __('Automatic'),
            'system' => __('Closed automatically'),
            null => '—',
            default => $method,
        };
    }
}
