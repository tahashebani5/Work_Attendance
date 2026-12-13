<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\AreaExit;
use App\Models\Attendance;
use App\Models\Department;
use App\Models\EmployeeRequest;
use App\Models\Holiday;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkLocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RequestsTest extends TestCase
{
    use RefreshDatabase;

    private const LAT = 32.8872;

    private const LNG = 13.1913;

    private User $employee;

    private User $manager;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo(now()->startOfWeek()->setTime(8, 5)); // Monday 08:05

        $office = WorkLocation::create(['name' => 'Office', 'latitude' => self::LAT, 'longitude' => self::LNG, 'radius_meters' => 150, 'is_active' => true]);
        $shift = Shift::create(['name' => 'Day', 'start_time' => '08:00', 'end_time' => '16:00', 'grace_minutes' => 15, 'work_days' => [1, 2, 3, 4, 5]]);
        $this->manager = User::factory()->create();
        $dept = Department::create(['name' => 'Ops', 'manager_id' => $this->manager->id]);
        $this->employee = User::factory()->create(['employee_code' => 'E1', 'work_location_id' => $office->id, 'shift_id' => $shift->id, 'department_id' => $dept->id, 'annual_leave_days' => 5]);

        $token = $this->postJson('/api/v1/auth/login', ['login' => 'E1', 'password' => 'password', 'device_uid' => 'p1'])->json('token');
        $this->headers = ['Authorization' => 'Bearer '.$token, 'X-Device-Id' => 'p1'];
    }

    /** Review as the manager in the admin panel, then go back to being the phone app. */
    private function review(string $decision): void
    {
        $this->actingAs($this->manager)->post('/admin/requests/'.EmployeeRequest::latest('id')->first()->id.'/review', ['decision' => $decision])->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();
        $this->flushSession();
    }

    private function ask(array $data)
    {
        return $this->postJson('/api/v1/requests', $data, $this->headers);
    }

    public function test_leave_counts_only_working_days_and_notifies_the_manager(): void
    {
        // Wednesday is a holiday; Monday to Sunday has 5 shift days, minus the holiday = 4.
        Holiday::create(['name' => 'Feast', 'starts_on' => today()->addDays(2), 'ends_on' => today()->addDays(2)]);

        $this->ask(['type' => 'leave', 'leave_type' => 'annual', 'starts_on' => today()->toDateString(), 'ends_on' => today()->addDays(6)->toDateString(), 'reason' => 'Family trip'])
            ->assertCreated()->assertJsonPath('data.days', 4)->assertJsonPath('data.status', 'pending');

        $this->assertSame('request_submitted', AppNotification::where('user_id', $this->manager->id)->sole()->type);
        $this->getJson('/api/v1/requests', $this->headers)->assertJsonPath('balance.pending', 4)->assertJsonPath('balance.left', 1);
    }

    public function test_annual_leave_cannot_exceed_the_balance(): void
    {
        $this->ask(['type' => 'leave', 'leave_type' => 'annual', 'starts_on' => today()->toDateString(), 'ends_on' => today()->addDays(13)->toDateString(), 'reason' => 'Long trip'])
            ->assertUnprocessable()->assertJsonValidationErrors('ends_on');
    }

    public function test_sick_leave_with_attachment_and_approval_marks_the_day(): void
    {
        $this->ask(['type' => 'leave', 'leave_type' => 'sick', 'starts_on' => today()->toDateString(), 'reason' => 'Flu', 'attachment' => UploadedFile::fake()->image('note.jpg')])->assertCreated();
        $request = EmployeeRequest::sole();
        $this->assertNotNull($request->attachment_path);

        $this->actingAs($this->manager)->post("/admin/requests/{$request->id}/review", ['decision' => 'approved', 'review_note' => 'Get well'])->assertRedirect();

        $this->assertSame('approved', $request->fresh()->status);
        $this->assertSame('request_reviewed', AppNotification::where('user_id', $this->employee->id)->latest('id')->first()->type);
        $this->actingAs($this->manager)->get('/admin')->assertSee('<span class="pill bl"><i></i>On leave</span>', false);
        $this->actingAs($this->manager)->get("/admin/requests/{$request->id}/attachment")->assertOk();
    }

    public function test_approved_permission_means_no_exit_alarm(): void
    {
        $this->post('/api/v1/attendance/check-in', ['latitude' => self::LAT, 'longitude' => self::LNG, 'accuracy' => 10, 'selfie' => UploadedFile::fake()->image('s.jpg')], $this->headers + ['Accept' => 'application/json'])->assertCreated();
        $this->ask(['type' => 'permission', 'starts_on' => today()->toDateString(), 'start_time' => '10:00', 'end_time' => '11:30', 'reason' => 'Bank'])->assertCreated();
        $this->review('approved');

        $this->travelTo(today()->setTime(10, 30));
        $this->postJson('/api/v1/location/ping', ['latitude' => self::LAT + 0.01, 'longitude' => self::LNG, 'accuracy' => 10], $this->headers)->assertOk();
        $this->assertSame(0, AreaExit::count());

        $this->travelTo(today()->setTime(12, 0));
        $this->postJson('/api/v1/location/ping', ['latitude' => self::LAT + 0.01, 'longitude' => self::LNG, 'accuracy' => 10], $this->headers)->assertOk();
        $this->assertSame(1, AreaExit::count());
    }

    public function test_approved_field_work_allows_check_in_away_from_the_area(): void
    {
        $this->ask(['type' => 'field_work', 'starts_on' => today()->toDateString(), 'place' => 'Client HQ', 'reason' => 'Installation'])->assertCreated();
        $this->review('approved');

        $this->post('/api/v1/attendance/check-in', ['latitude' => self::LAT + 0.05, 'longitude' => self::LNG, 'accuracy' => 10, 'selfie' => UploadedFile::fake()->image('s.jpg')], $this->headers + ['Accept' => 'application/json'])
            ->assertCreated();
        $this->assertSame('field_work', Attendance::sole()->check_in_method);
    }

    public function test_approved_correction_creates_the_missing_day(): void
    {
        $yesterday = today()->subDays(3); // the Friday before
        $this->ask(['type' => 'correction', 'starts_on' => $yesterday->toDateString(), 'start_time' => '08:30', 'end_time' => '17:00', 'reason' => 'Phone was dead'])->assertCreated();
        $this->actingAs($this->manager)->post('/admin/requests/'.EmployeeRequest::sole()->id.'/review', ['decision' => 'approved'])->assertSessionHasNoErrors();

        $day = Attendance::sole();
        $this->assertTrue($day->corrected);
        $this->assertSame('late', $day->status);
        $this->assertSame(30, $day->late_minutes);
        $this->assertSame(510, $day->worked_minutes);
        $this->assertSame(60, $day->overtime_minutes);
    }

    public function test_employee_can_cancel_a_pending_request_but_not_review_their_own(): void
    {
        $this->ask(['type' => 'permission', 'starts_on' => today()->toDateString(), 'start_time' => '10:00', 'end_time' => '11:00', 'reason' => 'Doctor'])->assertCreated();
        $id = EmployeeRequest::sole()->id;

        $this->postJson("/api/v1/requests/{$id}/cancel", [], $this->headers)->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->postJson("/api/v1/requests/{$id}/cancel", [], $this->headers)->assertUnprocessable();
    }
}
