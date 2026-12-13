<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\Attendance;
use App\Models\AttendanceEvent;
use App\Models\AuditLog;
use App\Models\OfflineSubmission;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\AttendanceSetup;
use Tests\TestCase;

class OfflineSyncTest extends TestCase
{
    use AttendanceSetup, RefreshDatabase;

    private const REASON = 'Phone had rebooted; time confirmed with the guard';

    private const EVENT_ELAPSED = 10_000_000;

    private array $headers;

    private User $admin;

    private CarbonImmutable $day;

    protected function setUp(): void
    {
        parent::setUp();
        $this->day = CarbonImmutable::now()->startOfWeek();
        $this->travelTo($this->day->setTime(7, 0));
        $this->setUpAttendance();
        $this->admin = User::factory()->admin()->create();
        Setting::put(Setting::OFFLINE_CHECK_IN, 'on', 'Offline check-in for the field office');
        $this->headers = $this->login();
    }

    /**
     * Captured at $captured (phone time-since-boot EVENT_ELAPSED), sent at $synced in the same boot unless overridden.
     */
    private function offline(string $type, string $captured, string $synced, array $extra = [], string $id = 'off-1', float $metersNorth = 0): TestResponse
    {
        $capturedAt = $this->day->setTimeFromTimeString($captured);
        $syncedAt = $this->day->setTimeFromTimeString($synced);
        if ($syncedAt->lt($capturedAt)) {
            $syncedAt = $syncedAt->addDay();
        }
        $this->travelTo($syncedAt);

        return $this->post('/api/v1/attendance/offline', array_merge($this->position($metersNorth), [
            'client_request_id' => $id,
            'type' => $type,
            'photo' => UploadedFile::fake()->image('p.jpg'),
            'photo_kind' => 'selfie',
            'event_elapsed_ms' => self::EVENT_ELAPSED,
            'event_boot_id' => '7',
            'sync_elapsed_ms' => self::EVENT_ELAPSED + $capturedAt->diffInMilliseconds($syncedAt),
            'sync_boot_id' => '7',
            'device_wall_time' => $capturedAt->toIso8601String(),
            'auto_time_enabled' => 1,
        ], $extra), $this->headers);
    }

    public function test_offline_check_in_applies_with_computed_time(): void
    {
        $this->offline('check_in', '08:05', '10:00')->assertOk()->assertJsonPath('status', 'applied');

        $day = Attendance::sole();
        $this->assertSame('08:05', $day->check_in_at->format('H:i'));
        $this->assertSame(0, $day->late_minutes);
        $this->assertTrue($day->check_in_offline);
        $this->assertTrue(AttendanceEvent::sole()->offline);
        $this->assertSame('same_boot', OfflineSubmission::sole()->time_source);
    }

    public function test_offline_check_in_outside_area_is_rejected_and_employee_notified(): void
    {
        $this->offline('check_in', '08:05', '10:00', metersNorth: 500)->assertOk()
            ->assertJsonPath('status', 'rejected')->assertJsonPath('reject_code', 'outside_area');

        $this->assertSame(0, Attendance::count());
        $this->assertTrue(AppNotification::where('user_id', $this->employee->id)->where('type', 'offline_rejected')->exists());

        $this->offline('check_in', '08:06', '10:01', ['is_mocked' => 1], id: 'off-2')->assertOk()
            ->assertJsonPath('status', 'rejected')->assertJsonPath('reject_code', 'mock_location');
    }

    public function test_unverified_time_goes_to_review_and_admin_approves(): void
    {
        $this->offline('check_in', '08:05', '10:00', ['sync_boot_id' => '8'])->assertOk()->assertJsonPath('status', 'pending_review');
        $this->assertSame(0, Attendance::count());
        $this->assertTrue(AppNotification::where('user_id', $this->admin->id)->where('type', 'offline_review')->exists());

        $submission = OfflineSubmission::sole();
        $this->assertContains('time_unverified', $submission->flags);

        $this->actingAs($this->admin)->post("/admin/offline/{$submission->id}/approve", [
            'reason' => self::REASON, 'at' => $this->day->setTime(8, 5)->format('Y-m-d H:i'),
        ])->assertSessionHasNoErrors();

        $day = Attendance::sole();
        $this->assertSame('08:05', $day->check_in_at->format('H:i'));
        $this->assertSame($this->admin->id, $day->check_in_by);
        $this->assertSame('applied', $submission->fresh()->status);
        $log = AuditLog::where('action', 'offline_approved')->sole();
        $this->assertSame(self::REASON, $log->reason);
    }

    public function test_admin_rejects_with_reason(): void
    {
        $this->offline('check_in', '08:05', '10:00', ['sync_boot_id' => '8'])->assertOk();
        $submission = OfflineSubmission::sole();

        $this->actingAs($this->admin)->post("/admin/offline/{$submission->id}/reject", ['reason' => '   '])->assertSessionHasErrors('reason');
        $this->actingAs($this->admin)->post("/admin/offline/{$submission->id}/reject", ['reason' => self::REASON])->assertSessionHasNoErrors();

        $this->assertSame('rejected', $submission->fresh()->status);
        $this->assertSame(0, Attendance::count());
        $this->assertSame(self::REASON, AuditLog::where('action', 'offline_rejected')->sole()->reason);
        $this->assertTrue(AppNotification::where('user_id', $this->employee->id)->where('type', 'offline_rejected')->exists());
    }

    public function test_offline_check_out_clears_missing_flag(): void
    {
        $this->travelTo($this->day->setTime(8, 5));
        $this->apiCheckIn($this->headers)->assertCreated();
        $this->travelTo($this->day->setTime(18, 1));
        $this->artisan('attendance:missing-checkouts')->assertSuccessful();

        $this->offline('check_out', '16:00', '18:30')->assertOk()->assertJsonPath('status', 'applied');

        $day = Attendance::sole();
        $this->assertFalse($day->check_out_missing);
        $this->assertSame(475, $day->worked_minutes);
        $this->assertTrue($day->check_out_offline);
    }

    public function test_second_check_in_same_day_is_conflict(): void
    {
        $this->travelTo($this->day->setTime(8, 5));
        $this->apiCheckIn($this->headers)->assertCreated();

        $this->offline('check_in', '08:10', '08:30')->assertOk()->assertJsonPath('status', 'pending_review');
        $this->assertContains('conflict', OfflineSubmission::sole()->flags);
        $this->assertSame(1, Attendance::count());
    }

    public function test_resend_returns_same_submission(): void
    {
        $first = $this->offline('check_in', '08:05', '10:00')->assertOk()->json();
        $again = $this->offline('check_in', '08:05', '10:05')->assertOk()->json();

        $this->assertSame($first, $again);
        $this->assertSame(1, OfflineSubmission::count());
        $this->assertSame(1, AttendanceEvent::count());
    }

    public function test_offline_disabled_goes_to_review(): void
    {
        Setting::put(Setting::OFFLINE_CHECK_IN, 'off', 'Offline check-in no longer needed');

        $this->offline('check_in', '08:05', '10:00')->assertOk()->assertJsonPath('status', 'pending_review');
        $this->assertContains('offline_disabled', OfflineSubmission::sole()->flags);
        $this->assertSame(0, Attendance::count());
    }

    public function test_auto_time_off_still_applies_with_note(): void
    {
        $this->offline('check_in', '08:05', '10:00', ['auto_time_enabled' => 0])->assertOk()->assertJsonPath('status', 'applied');

        $this->assertContains('auto_time_off', OfflineSubmission::sole()->notes);
    }

    public function test_gps_mismatch_goes_to_review(): void
    {
        $this->offline('check_in', '08:05', '10:00', $this->gpsSaying('07:30'))->assertOk()->assertJsonPath('status', 'pending_review');

        $this->assertContains('gps_time_mismatch', OfflineSubmission::sole()->flags);
        $this->assertSame(0, Attendance::count());
    }

    public function test_photo_required_by_the_rule(): void
    {
        $this->offline('check_in', '08:05', '10:00', ['photo' => null])->assertOk()
            ->assertJsonPath('status', 'rejected')->assertJsonPath('reject_code', 'photo_required');
    }

    public function test_review_page_lists_pending_with_flags_and_notes(): void
    {
        $this->offline('check_in', '08:05', '10:00', $this->gpsSaying('07:30') + [
            'auto_time_enabled' => 0,
            'device_wall_time' => $this->day->setTime(10, 5)->toIso8601String(),
        ])->assertOk();

        $this->actingAs($this->admin)->get('/admin/offline')->assertOk()
            ->assertSee(__('Phone clock was off by :n min', ['n' => 120]))
            ->assertSee(__('Automatic date & time was off'))
            ->assertSee(__('GPS time differs by :n min', ['n' => 35]));
    }

    public function test_report_and_dashboard_show_offline_items(): void
    {
        $this->offline('check_in', '08:05', '10:00')->assertOk();
        $this->offline('check_out', '15:00', '15:10', ['sync_boot_id' => '8'], id: 'off-2')->assertOk()->assertJsonPath('status', 'pending_review');
        $range = '?from='.$this->day->toDateString().'&to='.$this->day->addDay()->toDateString();

        $this->actingAs($this->admin)->get('/admin/reports'.$range)->assertOk()
            ->assertSee(__('Offline').' · '.__('synced :t', ['t' => '10:00']));
        $this->actingAs($this->admin)->get('/admin')->assertOk()
            ->assertSee(__('Offline items to review'))
            ->assertSee(route('admin.offline.index'), false);
    }

    public function test_auto_method_in_manual_mode_does_not_skip_the_photo(): void
    {
        $this->offline('check_in', '08:05', '10:00', ['photo' => null, 'method' => 'auto'])->assertOk()
            ->assertJsonPath('status', 'pending_review');

        $this->assertContains('auto_mode_off', OfflineSubmission::sole()->flags);
        $this->assertSame(0, Attendance::count());
    }

    public function test_auto_method_applies_in_auto_mode_without_photo(): void
    {
        Setting::put(Setting::ATTENDANCE_MODE, 'auto', 'Field office uses automatic check-in');

        $this->offline('check_in', '08:05', '10:00', ['photo' => null, 'method' => 'auto'])->assertOk()
            ->assertJsonPath('status', 'applied');
        $this->assertSame('auto', AttendanceEvent::sole()->method);
    }

    public function test_photo_kind_comes_from_the_server_not_the_phone(): void
    {
        // The employee must take a selfie: calling it an office photo would skip the face check.
        $this->offline('check_in', '08:05', '10:00', ['photo_kind' => 'office'])->assertOk()->assertJsonPath('status', 'applied');

        $this->assertSame('selfie', OfflineSubmission::sole()->photo_kind);
        $this->assertSame('selfie', Attendance::sole()->check_in_photo_kind);
    }

    public function test_manager_cannot_review(): void
    {
        $this->offline('check_in', '08:05', '10:00', ['sync_boot_id' => '8'])->assertOk();
        $manager = User::factory()->create();
        \App\Models\Department::create(['name' => 'Ops', 'manager_id' => $manager->id]);

        $this->actingAs($manager)->get('/admin/offline')->assertForbidden();
    }

    /** A GPS fix one minute before the capture whose satellite time puts the capture at $time. */
    private function gpsSaying(string $time): array
    {
        return [
            'gps_fix_utc_ms' => $this->day->setTimeFromTimeString($time)->subMinute()->getTimestampMs(),
            'gps_fix_elapsed_ms' => self::EVENT_ELAPSED - 60_000,
        ];
    }
}
