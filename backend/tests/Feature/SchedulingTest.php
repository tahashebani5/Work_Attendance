<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\Attendance;
use App\Models\Holiday;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkLocation;
use App\Services\GeoService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\AdminApi;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

class SchedulingTest extends TestCase
{
    use AdminApi, RefreshDatabase;

    private const LAT = 32.8872;

    private const LNG = 13.1913;

    private User $employee;

    private Shift $day;

    private Shift $night;

    private WorkLocation $office;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo(now()->startOfWeek()->setTime(8, 5)); // Monday 08:05

        $this->office = WorkLocation::create(['name' => 'Office', 'latitude' => self::LAT, 'longitude' => self::LNG, 'radius_meters' => 150, 'is_active' => true]);
        $this->day = Shift::create(['name' => 'Day', 'start_time' => '08:00', 'end_time' => '16:00', 'grace_minutes' => 15, 'work_days' => [1, 2, 3, 4, 5, 6, 7]]);
        $this->night = Shift::create(['name' => 'Late', 'start_time' => '07:00', 'end_time' => '15:00', 'grace_minutes' => 0, 'work_days' => [1, 2, 3, 4, 5, 6, 7]]);
        $this->employee = User::factory()->create(['employee_code' => 'E1', 'work_location_id' => $this->office->id, 'shift_id' => $this->day->id]);
    }

    private function headers(): array
    {
        $token = $this->postJson('/api/v1/auth/login', ['login' => 'E1', 'password' => 'password', 'device_uid' => 'p1'])->assertOk()->json('token');

        return ['Authorization' => 'Bearer '.$token, 'X-Device-Id' => 'p1'];
    }

    private function checkIn(array $headers, array $extra = [])
    {
        return $this->post('/api/v1/attendance/check-in', [
            'latitude' => self::LAT, 'longitude' => self::LNG, 'accuracy' => 10,
            'selfie' => UploadedFile::fake()->image('s.jpg'),
        ] + $extra, $headers + ['Accept' => 'application/json']);
    }

    public function test_dated_shift_replaces_the_default_shift(): void
    {
        // The rotation shift started at 07:00 with no grace, so 08:05 is 65 minutes late.
        $this->employee->shiftAssignments()->create(['shift_id' => $this->night->id, 'starts_on' => today()->subDay(), 'ends_on' => today()->addDays(6)]);
        $headers = $this->headers();

        $this->getJson('/api/v1/me', $headers)->assertJsonPath('shift.name', 'Late');
        $this->checkIn($headers)->assertCreated()->assertJsonPath('attendance.late_minutes', 65);
        $this->assertSame($this->night->id, Attendance::sole()->shift_id);
    }

    public function test_holiday_is_not_an_absence(): void
    {
        Holiday::create(['name' => 'National day', 'starts_on' => today(), 'ends_on' => today()]);
        $this->travelTo(today()->setTime(11, 0));
        $this->getJson('/api/v1/me', $this->headers())->assertJsonPath('day.status', 'holiday')->assertJsonPath('day.holiday', 'National day');

        $this->adminApi('GET', 'overview', [], User::factory()->admin()->create())
            ->assertOk()
            ->assertJsonPath('holiday', 'National day')
            ->assertJsonPath('rows.0.state', 'holiday')
            ->assertJsonPath('counts.absent', 0);

    }

    public function test_staying_late_counts_as_overtime(): void
    {
        $headers = $this->headers();
        $this->checkIn($headers)->assertCreated();

        $this->travelTo(today()->setTime(17, 10));
        $this->post('/api/v1/attendance/check-out', ['latitude' => self::LAT, 'longitude' => self::LNG, 'accuracy' => 10], $headers + ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('attendance.overtime_minutes', 70);
    }

    public function test_a_few_minutes_late_is_not_overtime(): void
    {
        $headers = $this->headers();
        $this->checkIn($headers)->assertCreated();

        $this->travelTo(today()->setTime(16, 10));
        $this->post('/api/v1/attendance/check-out', ['latitude' => self::LAT, 'longitude' => self::LNG, 'accuracy' => 10], $headers + ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('attendance.overtime_minutes', 0);
    }

    public function test_reminders_before_the_shift_and_after_it_ends(): void
    {
        $this->travelTo(today()->setTime(7, 50));
        $this->artisan('attendance:reminders')->assertSuccessful();
        $this->artisan('attendance:reminders')->assertSuccessful(); // not sent twice

        $this->assertSame(1, AppNotification::where('type', 'shift_reminder')->count());

        Attendance::create(['user_id' => $this->employee->id, 'shift_id' => $this->day->id, 'work_date' => today(), 'check_in_at' => today()->setTime(8, 0), 'check_in_lat' => 1, 'check_in_lng' => 1]);
        $this->travelTo(today()->setTime(16, 45));
        $this->artisan('attendance:reminders')->assertSuccessful();

        $this->assertSame(1, AppNotification::where('type', 'checkout_reminder')->count());
    }

    public function test_polygon_area_inside_and_outside(): void
    {
        $geo = app(GeoService::class);
        // A square of about 220 m around the office.
        $d = 0.001;
        $this->office->update(['polygon' => [[self::LAT - $d, self::LNG - $d], [self::LAT - $d, self::LNG + $d], [self::LAT + $d, self::LNG + $d], [self::LAT + $d, self::LNG - $d]]]);
        $area = $this->office->fresh();

        $this->assertTrue($geo->isInside($area, self::LAT, self::LNG));
        $this->assertFalse($geo->isInside($area, self::LAT + 0.002, self::LNG));
        // 0.001° of latitude past the edge ≈ 110 m.
        $this->assertEqualsWithDelta(110, $geo->distanceOutside($area, self::LAT + 0.002, self::LNG), 3);
    }
}
