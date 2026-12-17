<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\AttendanceEvent;
use App\Models\EmployeeRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AttendanceSetup;
use Tests\Concerns\AdminApi;
use Tests\TestCase;

class CheckOutOutcomesTest extends TestCase
{
    use AdminApi, AttendanceSetup, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfWeek()->setTime(8, 5));
        $this->admin = User::factory()->admin()->create(['name' => 'Head Admin']);
    }

    /** Check in at 08:05 and forget to check out; the job runs at 18:01 (shift end 16:00 + 120 min + 1). */
    private function forgetCheckOut(): array
    {
        $headers = $this->login();
        $this->apiCheckIn($headers)->assertCreated();
        $this->travelTo(now()->setTime(18, 1));
        $this->artisan('attendance:missing-checkouts')->assertSuccessful();

        return $headers;
    }

    public function test_check_out_before_shift_end_records_early_leave(): void
    {
        $this->setUpAttendance();
        $headers = $this->login();

        $this->apiCheckIn($headers)->assertCreated();
        $this->travelTo(now()->setTime(15, 30));
        $this->apiCheckOut($headers)->assertOk()->assertJsonPath('attendance.early_leave_minutes', 30);

        $this->travelTo(now()->addDay()->setTime(8, 5));
        $this->apiCheckIn($headers)->assertCreated();
        $this->travelTo(now()->setTime(16, 10));
        $this->apiCheckOut($headers)->assertOk()->assertJsonPath('attendance.early_leave_minutes', 0);
    }

    public function test_night_shift_early_leave(): void
    {
        $this->setUpAttendance('22:00', '06:00');
        $this->travelTo(now()->setTime(22, 0));
        $headers = $this->login();

        $this->apiCheckIn($headers)->assertCreated();
        $this->travelTo(now()->addDay()->setTime(5, 0));
        $this->apiCheckOut($headers)->assertOk()->assertJsonPath('attendance.early_leave_minutes', 60);
    }

    public function test_forgotten_check_out_is_marked_missing_not_closed(): void
    {
        $this->setUpAttendance();
        $this->forgetCheckOut();

        $day = $this->employee->attendances()->sole();
        $this->assertNull($day->check_out_at);
        $this->assertTrue($day->check_out_missing);
        $this->assertNull($day->worked_minutes);
        $this->assertTrue(AppNotification::where('user_id', $this->admin->id)->where('type', 'missing_check_out')->exists());
    }

    public function test_missing_day_does_not_block_the_next_day(): void
    {
        $this->setUpAttendance();
        $headers = $this->forgetCheckOut();

        $this->travelTo(now()->addDay()->setTime(8, 0));
        $this->apiCheckOut($headers)->assertStatus(422)->assertJsonPath('code', 'not_checked_in');

        $this->travelTo(now()->setTime(8, 5));
        $this->apiCheckIn($headers)->assertCreated();
    }

    public function test_approved_correction_clears_missing_flag(): void
    {
        $this->setUpAttendance();
        $headers = $this->forgetCheckOut();

        $this->postJson('/api/v1/requests', ['type' => 'correction', 'starts_on' => today()->toDateString(), 'end_time' => '16:00', 'reason' => 'Forgot to check out'], $headers)->assertCreated();
        $this->adminApi('POST', 'requests/'.EmployeeRequest::sole()->id.'/review', ['decision' => 'approved'])->assertOk();

        $day = $this->employee->attendances()->sole();
        $this->assertFalse($day->check_out_missing);
        $this->assertSame(475, $day->worked_minutes);
        $this->assertSame(['correction'], AttendanceEvent::where('type', 'check_out')->pluck('method')->all());
        $checkIn = AttendanceEvent::where('type', 'check_in')->sole();
        $this->assertSame(['gps', '08:05'], [$checkIn->method, $checkIn->occurred_at->format('H:i')]);
    }

    public function test_report_marks_missing_and_early_leave(): void
    {
        $this->setUpAttendance();
        $headers = $this->forgetCheckOut();

        $this->travelTo(now()->addDay()->setTime(8, 5));
        $this->apiCheckIn($headers)->assertCreated();
        $this->travelTo(now()->setTime(15, 30));
        $this->apiCheckOut($headers)->assertOk();

        // 'to' is one day later: SQLite stores work_date with a time, so a same-day 'to' would drop the last day.
        $range = '?from='.now()->subDay()->toDateString().'&to='.now()->addDay()->toDateString();

        $days = collect($this->adminApi('GET', 'reports/attendance'.$range)->assertOk()->json('data'));
        $this->assertTrue($days->contains('check_out_missing', true));
        $this->assertTrue($days->contains(fn ($d) => $d['early_leave_minutes'] > 0));

        $this->adminApi('GET', 'reports/attendance'.$range.'&missing=1')->assertOk()->assertJsonPath('meta.total', 1);
    }
}
