<?php

use Illuminate\Support\Facades\Schedule;

// Run the scheduler every minute:  php artisan schedule:work   (development)
// or a cron / Windows Task Scheduler entry for `php artisan schedule:run` (production).
Schedule::command('attendance:selfies')->everyMinute()->withoutOverlapping();
Schedule::command('attendance:exits')->everyMinute()->withoutOverlapping();
Schedule::command('attendance:missing-checkouts')->everyFifteenMinutes();
Schedule::command('audit:verify')->daily();
Schedule::command('attendance:reminders')->everyFiveMinutes()->withoutOverlapping();

// Delete location pings older than 90 days (privacy + keep the table small).
Schedule::call(fn () => \App\Models\LocationPing::where('created_at', '<', now()->subDays(90))->delete())->daily();

// Delete notifications older than 90 days (see AppNotification::prunable).
Schedule::command('model:prune', ['--model' => [\App\Models\AppNotification::class]])->daily();
