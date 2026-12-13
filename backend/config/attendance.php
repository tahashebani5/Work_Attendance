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

    // Open days are marked "check-out not recorded" (for admin review) this many minutes after the shift ends.
    'missing_check_out_after_minutes' => 120,

    // An offline check-in or check-out older than this when it reaches the server goes to admin review.
    'offline_max_hours' => (int) env('ATTENDANCE_OFFLINE_MAX_HOURS', 72),

    // How many minutes before the shift start an employee may check in.
    'early_check_in_minutes' => 60,

    // Where selfies are stored (private disk, served only to admins / the owner).
    'selfie_disk' => env('ATTENDANCE_SELFIE_DISK', 'local'),

    // Overtime counts only when the employee stays at least this many minutes after the shift end.
    'overtime_min_minutes' => (int) env('ATTENDANCE_OVERTIME_MIN_MINUTES', 15),

    // Refuse check-in from rooted / jailbroken phones and emulators (they are always flagged in the admin panel).
    'block_rooted_devices' => (bool) env('ATTENDANCE_BLOCK_ROOTED_DEVICES', false),

    // Push reminders: before the shift starts, and after it ends while still checked in.
    'shift_reminder_minutes' => (int) env('ATTENDANCE_SHIFT_REMINDER_MINUTES', 15),
    'checkout_reminder_minutes' => (int) env('ATTENDANCE_CHECKOUT_REMINDER_MINUTES', 30),

    // Compare every selfie with the employee's reference photo. See App\Services\FaceMatcher.
    'face_match' => [
        'driver' => env('FACE_MATCH_DRIVER', 'none'), // none | rekognition | http
        'threshold' => (float) env('FACE_MATCH_THRESHOLD', 80), // below this score the selfie is flagged
        'http_url' => env('FACE_MATCH_URL'),
        'http_token' => env('FACE_MATCH_TOKEN'),
        'aws_key' => env('AWS_ACCESS_KEY_ID'),
        'aws_secret' => env('AWS_SECRET_ACCESS_KEY'),
        'aws_region' => env('AWS_DEFAULT_REGION', 'eu-west-1'),
    ],
];
