<?php

namespace Tests\Feature;

use App\Models\AttendanceEvent;
use App\Models\Device;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AttendanceSetup;
use Tests\TestCase;

class AttendanceEventsTest extends TestCase
{
    use AttendanceSetup, RefreshDatabase;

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
}
