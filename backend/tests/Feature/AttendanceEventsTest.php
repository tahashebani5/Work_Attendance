<?php

namespace Tests\Feature;

use App\Models\AttendanceEvent;
use App\Models\Device;
use App\Models\EmployeeRequest;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AttendanceSetup;
use Tests\Concerns\AdminApi;
use Tests\TestCase;

class AttendanceEventsTest extends TestCase
{
    use AdminApi, AttendanceSetup, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfWeek()->setTime(8, 5));
        $this->setUpAttendance();
    }

    public function test_check_in_and_check_out_each_write_an_event(): void
    {
        $headers = $this->login();
        $this->apiCheckIn($headers)->assertCreated();
        $this->travelTo(now()->setTime(16, 5));
        $this->apiCheckOut($headers)->assertOk();

        $attendance = $this->employee->attendances()->first();
        $events = AttendanceEvent::orderBy('id')->get();
        $device = Device::where('device_uid', 'phone-1')->first();

        $this->assertSame(['check_in', 'check_out'], $events->pluck('type')->all());
        $this->assertSame(['gps', 'gps'], $events->pluck('method')->all());
        $this->assertSame([$device->id, $device->id], $events->pluck('device_id')->all());
        $this->assertTrue($events[0]->occurred_at->equalTo($attendance->check_in_at));
        $this->assertTrue($events[1]->occurred_at->equalTo($attendance->check_out_at));
        $this->assertNotNull($events[0]->selfie);
        $this->assertSame($attendance->id, $events[0]->attendance_id);
        $this->assertSame('gps', $attendance->check_out_method);
    }

    public function test_failed_check_in_writes_no_event(): void
    {
        $this->apiCheckIn($this->login(), 500)->assertStatus(422)->assertJsonPath('code', 'outside_area');

        $this->assertSame(0, AttendanceEvent::count());
    }

    public function test_database_refuses_to_change_events(): void
    {
        $this->apiCheckIn($this->login())->assertCreated();
        $this->assertSame(1, DB::table('attendance_events')->count());

        $this->expectException(QueryException::class);
        DB::table('attendance_events')->update(['method' => 'qr']);
    }

    public function test_database_refuses_to_delete_events(): void
    {
        $this->apiCheckIn($this->login())->assertCreated();
        $this->assertSame(1, DB::table('attendance_events')->count());

        $this->expectException(QueryException::class);
        DB::table('attendance_events')->delete();
    }

    /** Employee checks in late at 08:40, asks to correct it to 08:00, an admin approves. */
    private function correctLateCheckIn(): User
    {
        $this->travelTo(now()->setTime(8, 40));
        $headers = $this->login();
        $this->apiCheckIn($headers)->assertCreated();
        $this->postJson('/api/v1/requests', ['type' => 'correction', 'starts_on' => today()->toDateString(), 'start_time' => '08:00', 'reason' => 'Gate scanner was down'], $headers)->assertCreated();

        $admin = User::factory()->admin()->create();
        $this->adminApi('POST', 'requests/'.EmployeeRequest::sole()->id.'/review', ['decision' => 'approved'], $admin)->assertOk();

        return $admin;
    }

    public function test_correction_adds_superseding_event_and_keeps_original(): void
    {
        $admin = $this->correctLateCheckIn();

        $attendance = $this->employee->attendances()->sole();
        [$original, $correction] = AttendanceEvent::where('type', 'check_in')->orderBy('id')->get()->all();

        $this->assertSame('correction', $correction->method);
        $this->assertSame($original->id, $correction->supersedes_id);
        $this->assertSame($admin->id, $correction->actor_id);
        $this->assertSame('Gate scanner was down', $correction->reason);
        $this->assertSame('08:00', $correction->occurred_at->format('H:i'));
        $this->assertSame($correction->id, $attendance->currentEvent('check_in')->id);
        $this->assertSame('08:40', $original->fresh()->occurred_at->format('H:i'));
        $this->assertSame(0, $attendance->late_minutes);
    }

    public function test_report_page_shows_original_and_correction(): void
    {
        $admin = $this->correctLateCheckIn();
        $attendance = $this->employee->attendances()->sole();
        $first = AttendanceEvent::orderBy('id')->first();

        $events = $this->adminApi('GET', 'reports/attendance/'.$attendance->id, [], $admin)->assertOk()->json('data.events');

        $this->assertSame([$first->id, $first->id + 1], array_column($events, 'id'));
        $this->assertStringContainsString('T08:40:00', $events[0]['occurred_at']);
        $this->assertTrue($events[0]['superseded']);
        $this->assertStringContainsString('T08:00:00', $events[1]['occurred_at']);
        $this->assertSame('correction', $events[1]['method']);
    }
}
