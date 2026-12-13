<?php

namespace Database\Seeders;

use App\Models\SelfiePolicy;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkLocation;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Demo data. Change the work area coordinates to your real office in the admin panel.
     */
    public function run(): void
    {
        // On a server, set ADMIN_EMAIL and ADMIN_PASSWORD before seeding.
        User::updateOrCreate(['email' => env('ADMIN_EMAIL', 'admin@example.com')], [
            'name' => 'Admin',
            'password' => env('ADMIN_PASSWORD', 'password'),
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $office = WorkLocation::firstOrCreate(['name' => 'Main office'], [
            'address' => 'Tripoli',
            'latitude' => 32.8872000,
            'longitude' => 13.1913000,
            'radius_meters' => 150,
            'is_active' => true,
        ]);

        $shift = Shift::firstOrCreate(['name' => 'Morning shift'], [
            'start_time' => '08:00',
            'end_time' => '16:00',
            'grace_minutes' => 15,
            'work_days' => [7, 1, 2, 3, 4], // Sunday – Thursday
        ]);

        SelfiePolicy::firstOrCreate(['name' => 'Every hour'], [
            'interval_minutes' => 60,
            'response_minutes' => 5,
            'randomize' => true,
            'is_default' => true,
            'is_active' => true,
        ]);

        SelfiePolicy::firstOrCreate(['name' => 'Every 30 minutes'], [
            'interval_minutes' => 30,
            'response_minutes' => 5,
            'randomize' => true,
            'is_active' => true,
        ]);

        User::updateOrCreate(['email' => 'employee@example.com'], [
            'name' => 'Demo Employee',
            'employee_code' => 'EMP001',
            'password' => 'password',
            'role' => User::ROLE_EMPLOYEE,
            'job_title' => 'Accountant',
            'department_id' => \App\Models\Department::firstOrCreate(['name' => 'Finance'])->id,
            'work_location_id' => $office->id,
            'shift_id' => $shift->id,
            'is_active' => true,
        ]);
    }
}
