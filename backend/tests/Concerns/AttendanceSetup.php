<?php

namespace Tests\Concerns;

use App\Models\SelfiePolicy;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkLocation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/** An office, a day shift (08:00–16:00, 15 min grace, every day) and one employee, like AttendanceFlowTest. */
trait AttendanceSetup
{
    protected const OFFICE_LAT = 32.8872;

    protected const OFFICE_LNG = 13.1913;

    protected User $employee;

    protected WorkLocation $office;

    protected Shift $shift;

    protected function setUpAttendance(string $start = '08:00', string $end = '16:00'): void
    {
        Storage::fake('local');

        $this->office = WorkLocation::create(['name' => 'Office', 'latitude' => self::OFFICE_LAT, 'longitude' => self::OFFICE_LNG, 'radius_meters' => 150, 'is_active' => true]);
        $this->shift = Shift::create(['name' => 'Day', 'start_time' => $start, 'end_time' => $end, 'grace_minutes' => 15, 'work_days' => [1, 2, 3, 4, 5, 6, 7]]);
        SelfiePolicy::create(['name' => 'Hourly', 'interval_minutes' => 60, 'response_minutes' => 5, 'randomize' => false, 'is_default' => true, 'is_active' => true]);

        $this->employee = User::factory()->create([
            'name' => 'Employee One',
            'email' => 'emp@test.com',
            'employee_code' => 'E1',
            'work_location_id' => $this->office->id,
            'shift_id' => $this->shift->id,
        ]);
    }

    protected function login(string $device = 'phone-1'): array
    {
        $token = $this->postJson('/api/v1/auth/login', [
            'login' => 'E1', 'password' => 'password', 'device_uid' => $device, 'platform' => 'android',
        ])->assertOk()->json('token');

        return ['Authorization' => 'Bearer '.$token, 'X-Device-Id' => $device, 'Accept' => 'application/json'];
    }

    protected function position(float $metersNorth = 0, array $extra = []): array
    {
        // 1 degree latitude ≈ 111,320 m
        return ['latitude' => self::OFFICE_LAT + $metersNorth / 111320, 'longitude' => self::OFFICE_LNG, 'accuracy' => 10] + $extra;
    }

    protected function apiCheckIn(array $headers, float $metersNorth = 0): TestResponse
    {
        return $this->post('/api/v1/attendance/check-in', $this->position($metersNorth, ['selfie' => UploadedFile::fake()->image('s.jpg')]), $headers);
    }

    protected function apiCheckOut(array $headers): TestResponse
    {
        return $this->post('/api/v1/attendance/check-out', $this->position(0, ['selfie' => UploadedFile::fake()->image('s.jpg')]), $headers);
    }
}
