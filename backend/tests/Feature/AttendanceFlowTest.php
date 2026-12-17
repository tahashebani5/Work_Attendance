<?php

namespace Tests\Feature;

use App\Models\AreaExit;
use App\Models\SelfiePolicy;
use App\Models\SelfieRequest;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkLocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\AdminApi;
use Tests\TestCase;

class AttendanceFlowTest extends TestCase
{
    use AdminApi, RefreshDatabase;

    private const OFFICE_LAT = 32.8872;

    private const OFFICE_LNG = 13.1913;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->travelTo(now()->startOfWeek()->setTime(8, 5)); // 08:05 (all days are work days in this test)

        $office = WorkLocation::create(['name' => 'Office', 'latitude' => self::OFFICE_LAT, 'longitude' => self::OFFICE_LNG, 'radius_meters' => 150, 'is_active' => true]);
        $shift = Shift::create(['name' => 'Day', 'start_time' => '08:00', 'end_time' => '16:00', 'grace_minutes' => 15, 'work_days' => [1, 2, 3, 4, 5, 6, 7]]);
        SelfiePolicy::create(['name' => 'Hourly', 'interval_minutes' => 60, 'response_minutes' => 5, 'randomize' => false, 'is_default' => true, 'is_active' => true]);

        $this->employee = User::factory()->create([
            'email' => 'emp@test.com',
            'employee_code' => 'E1',
            'work_location_id' => $office->id,
            'shift_id' => $shift->id,
        ]);
    }

    private function login(string $device = 'phone-1'): array
    {
        $token = $this->postJson('/api/v1/auth/login', [
            'login' => 'E1', 'password' => 'password', 'device_uid' => $device, 'platform' => 'android',
        ])->assertOk()->json('token');

        return ['Authorization' => 'Bearer '.$token, 'X-Device-Id' => $device];
    }

    private function position(float $metersNorth = 0, array $extra = []): array
    {
        // 1 degree latitude ≈ 111,320 m
        return ['latitude' => self::OFFICE_LAT + $metersNorth / 111320, 'longitude' => self::OFFICE_LNG, 'accuracy' => 10] + $extra;
    }

    public function test_first_phone_is_approved_and_second_phone_needs_approval(): void
    {
        $this->login('phone-1');

        $this->postJson('/api/v1/auth/login', ['login' => 'emp@test.com', 'password' => 'password', 'device_uid' => 'phone-2'])
            ->assertForbidden()
            ->assertJsonPath('code', 'device_not_approved');
    }

    public function test_requests_from_another_device_are_blocked(): void
    {
        $headers = $this->login('phone-1');
        $headers['X-Device-Id'] = 'someone-else';

        $this->getJson('/api/v1/me', $headers)->assertForbidden();
    }

    public function test_check_in_works_inside_the_area(): void
    {
        $headers = $this->login();

        $this->post('/api/v1/attendance/check-in', $this->position(50, ['selfie' => UploadedFile::fake()->image('s.jpg')]), $headers + ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('attendance.status', 'on_time');

        $attendance = $this->employee->attendances()->first();
        $this->assertNotNull($attendance->next_selfie_at);
        Storage::disk('local')->assertExists($attendance->check_in_selfie);
    }

    public function test_check_in_is_refused_outside_the_area(): void
    {
        $headers = $this->login();

        $this->post('/api/v1/attendance/check-in', $this->position(500, ['selfie' => UploadedFile::fake()->image('s.jpg')]), $headers + ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'outside_area');
    }

    public function test_fake_gps_is_refused(): void
    {
        $headers = $this->login();

        $this->post('/api/v1/attendance/check-in', $this->position(0, ['is_mocked' => 1, 'selfie' => UploadedFile::fake()->image('s.jpg')]), $headers + ['Accept' => 'application/json'])
            ->assertForbidden()
            ->assertJsonPath('code', 'mock_location');
    }

    public function test_late_check_in_is_marked_late(): void
    {
        $this->travelTo(now()->setTime(8, 40));
        $headers = $this->login();

        $this->post('/api/v1/attendance/check-in', $this->position(0, ['selfie' => UploadedFile::fake()->image('s.jpg')]), $headers + ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('attendance.status', 'late')
            ->assertJsonPath('attendance.late_minutes', 40);
    }

    public function test_leaving_the_area_opens_an_exit_and_coming_back_closes_it(): void
    {
        $headers = $this->login();
        $this->post('/api/v1/attendance/check-in', $this->position(0, ['selfie' => UploadedFile::fake()->image('s.jpg')]), $headers + ['Accept' => 'application/json'])->assertCreated();

        $this->travel(30)->minutes();
        $exitId = $this->postJson('/api/v1/location/ping', $this->position(800), $headers)
            ->assertOk()
            ->assertJsonPath('inside', false)
            ->json('open_exit.id');

        $this->assertNotNull($exitId);

        $this->postJson("/api/v1/exits/{$exitId}/reason", ['reason' => 'Bank errand for the company'], $headers)->assertOk();

        $this->travel(20)->minutes();
        $this->postJson('/api/v1/location/ping', $this->position(10), $headers)->assertJsonPath('inside', true);

        $exit = AreaExit::find($exitId);
        $this->assertNotNull($exit->returned_at);
        $this->assertSame(20, $exit->duration_minutes);
        $this->assertSame(AreaExit::STATUS_PENDING_REVIEW, $exit->status);
        $this->assertSame(20, $this->employee->attendances()->first()->outside_minutes);
    }

    public function test_exit_reminder_and_escalation(): void
    {
        $headers = $this->login();
        $this->post('/api/v1/attendance/check-in', $this->position(0, ['selfie' => UploadedFile::fake()->image('s.jpg')]), $headers + ['Accept' => 'application/json']);
        $this->postJson('/api/v1/location/ping', $this->position(800), $headers);

        $this->travel(6)->minutes();
        $this->artisan('attendance:exits')->assertSuccessful();
        $this->assertNotNull(AreaExit::first()->reminded_at);
        $this->assertNull(AreaExit::first()->escalated_at);

        $this->travel(10)->minutes();
        $this->artisan('attendance:exits')->assertSuccessful();
        $this->assertNotNull(AreaExit::first()->escalated_at);
    }

    public function test_selfie_is_requested_on_schedule_and_can_be_submitted(): void
    {
        $headers = $this->login();
        $this->post('/api/v1/attendance/check-in', $this->position(0, ['selfie' => UploadedFile::fake()->image('s.jpg')]), $headers + ['Accept' => 'application/json']);

        $this->travel(61)->minutes();
        $this->artisan('attendance:selfies')->assertSuccessful();

        $id = $this->getJson('/api/v1/selfies/pending', $headers)->assertOk()->json('data.id');
        $this->assertNotNull($id);

        $this->post("/api/v1/selfies/{$id}", $this->position(0, ['photo' => UploadedFile::fake()->image('p.jpg'), 'liveness_passed' => 1]), $headers + ['Accept' => 'application/json'])
            ->assertOk();

        $this->assertSame(SelfieRequest::STATUS_TAKEN, SelfieRequest::find($id)->status);
        $this->assertTrue(SelfieRequest::find($id)->inside_area);
    }

    public function test_unanswered_selfie_becomes_missed(): void
    {
        $headers = $this->login();
        $this->post('/api/v1/attendance/check-in', $this->position(0, ['selfie' => UploadedFile::fake()->image('s.jpg')]), $headers + ['Accept' => 'application/json']);

        $this->travel(61)->minutes();
        $this->artisan('attendance:selfies');
        $this->travel(10)->minutes();
        $this->artisan('attendance:selfies');

        $this->assertSame(SelfieRequest::STATUS_MISSED, SelfieRequest::first()->status);
    }

    public function test_check_out_closes_the_day(): void
    {
        $headers = $this->login();
        $this->post('/api/v1/attendance/check-in', $this->position(0, ['selfie' => UploadedFile::fake()->image('s.jpg')]), $headers + ['Accept' => 'application/json']);

        $this->travelTo(now()->setTime(16, 2));
        $this->postJson('/api/v1/attendance/check-out', $this->position(20), $headers)
            ->assertOk()
            ->assertJsonPath('attendance.is_open', false);

        $this->assertSame(477, $this->employee->attendances()->first()->worked_minutes);
    }

    public function test_admin_pages_load(): void
    {
        $admin = User::factory()->admin()->create();

        foreach (['overview', 'lookups', 'badges', 'employees', "employees/{$this->employee->id}", 'locations', "locations/{$this->employee->work_location_id}", 'shifts', 'policies',
            'departments', 'holidays', 'announcements', 'exits', 'requests', 'selfies', 'reports/attendance', 'reports/monthly', 'audit', 'offline', 'settings', 'auth/me'] as $url) {
            $this->adminApi('GET', $url, [], $admin)->assertOk();
        }

        // A plain employee can't sign in to the dashboard, even with a dashboard-named token.
        $this->adminApi('GET', 'overview', [], $this->employee)->assertForbidden();
    }

    public function test_admin_api_answers_in_arabic(): void
    {
        $admin = User::factory()->admin()->create();

        // The dashboard asks for Arabic messages (Accept-Language: ar).
        $this->app['auth']->forgetGuards();
        $token = $admin->createToken(\App\Http\Controllers\Api\Admin\AuthController::TOKEN_NAME)->plainTextToken;
        $this->postJson('/api/v1/admin/holidays', [], ['Authorization' => 'Bearer '.$token, 'Accept-Language' => 'ar'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.name.0', 'حقل الاسم مطلوب.');
        $this->postJson('/api/v1/admin/devices/999999/approve', [], ['Authorization' => 'Bearer '.$token, 'Accept-Language' => 'ar'])->assertNotFound();
    }
}
