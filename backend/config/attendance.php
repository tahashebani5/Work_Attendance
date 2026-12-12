<?php

return [
    // GPS readings less accurate than this (meters) are rejected for check-in/out.
    'max_gps_accuracy' => (int) env('ATTENDANCE_MAX_GPS_ACCURACY', 80),

    // Reject readings that the phone reports as coming from a fake-GPS app.
    'block_mock_location' => (bool) env('ATTENDANCE_BLOCK_MOCK_LOCATION', true),

    // Minutes after leaving the area before a reminder push is sent.
    'exit_reminder_minutes' => (int) env('ATTENDANCE_EXIT_REMINDER_MINUTES', 5),

    // Minutes after leaving the area (with no reason and no return) before the exit is escalated to admins.
    'exit_escalate_minutes' => (int) env('ATTENDANCE_EXIT_ESCALATE_MINUTES', 15),

    // How often the app sends its location while checked in.
    'ping_interval_minutes' => (int) env('ATTENDANCE_PING_INTERVAL_MINUTES', 10),

    // No location ping for this long while checked in = "signal lost" flag.
    'signal_lost_minutes' => (int) env('ATTENDANCE_SIGNAL_LOST_MINUTES', 30),

    // Open attendances are closed automatically this many minutes after the shift ends.
    'auto_checkout_after_minutes' => 120,

    // How many minutes before the shift start an employee may check in.
    'early_check_in_minutes' => 60,

    // Where selfies are stored (private disk, served only to admins / the owner).
    'selfie_disk' => env('ATTENDANCE_SELFIE_DISK', 'local'),
];
