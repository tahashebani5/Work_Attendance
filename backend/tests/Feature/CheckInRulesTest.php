<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceEvent;
use App\Models\EmployeeRequest;
use App\Models\Setting;
use App\Services\FaceMatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\AttendanceSetup;
use Tests\Concerns\AdminApi;
use Tests\TestCase;

class CheckInRulesTest extends TestCase
{
    use AdminApi, AttendanceSetup, RefreshDatabase;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfWeek()->setTime(8, 5));
        $this->setUpAttendance();
        $this->employee->update(['face_photo_path' => 'faces/1.jpg']);
        $this->headers = $this->login();
    }

    private function checkIn(array $fields = [], bool $photo = false, float $metersNorth = 0)
    {
        $data = array_merge($this->position($metersNorth), $fields);
        if ($photo) {
            $data['selfie'] = UploadedFile::fake()->image('p.jpg');
        }

        return $this->post('/api/v1/attendance/check-in', $data, $this->headers);
    }

    private function autoMode(): void
    {
        Setting::put(Setting::ATTENDANCE_MODE, 'auto', 'Trying automatic check-in');
    }

    public function test_photo_required_by_default(): void
    {
        $this->checkIn()->assertStatus(422)->assertJsonValidationErrors('selfie');
    }

    public function test_photo_off_for_employee_allows_check_in_without_photo(): void
    {
        $this->employee->update(['check_in_photo' => 'off']);

        $this->checkIn()->assertCreated();
        $this->assertNull(Attendance::sole()->check_in_selfie);
    }

    public function test_office_photo_is_stored_with_kind_and_not_face_matched(): void
    {
        $faces = $this->spy(FaceMatcher::class);
        $this->employee->update(['check_in_photo_kind' => 'office']);

        $this->checkIn(photo: true)->assertCreated();

        $day = Attendance::sole();
        $this->assertSame('office', $day->check_in_photo_kind);
        $this->assertNotNull($day->check_in_selfie);
        $this->assertSame('office', AttendanceEvent::sole()->photo_kind);
        $faces->shouldNotHaveReceived('scoreLater');
    }

    public function test_report_labels_office_photo(): void
    {
        $this->employee->update(['check_in_photo_kind' => 'office']);
        $this->checkIn(photo: true)->assertCreated();
        $admin = \App\Models\User::factory()->admin()->create();

        $this->adminApi('GET', 'reports/attendance/'.Attendance::sole()->id, [], $admin)->assertOk()->assertJsonPath('data.check_in.photo_kind', 'office');
    }

    public function test_selfie_is_face_matched(): void
    {
        $faces = $this->spy(FaceMatcher::class);

        $this->checkIn(photo: true)->assertCreated();

        $this->assertSame('selfie', Attendance::sole()->check_in_photo_kind);
        $faces->shouldHaveReceived('scoreLater')->once();
    }

    public function test_auto_check_in_without_photo_in_auto_mode(): void
    {
        $this->autoMode();

        $this->checkIn(['method' => 'auto'])->assertCreated()->assertJsonPath('attendance.check_in_method', 'auto');
        $this->assertNull(Attendance::sole()->check_in_selfie);
    }

    public function test_auto_check_in_refused_in_manual_mode(): void
    {
        $this->checkIn(['method' => 'auto'], photo: true)->assertStatus(422)->assertJsonPath('code', 'auto_mode_off');
        $this->assertSame(0, Attendance::count());
    }

    public function test_auto_check_in_runs_location_checks(): void
    {
        $this->autoMode();
        EmployeeRequest::create([
            'user_id' => $this->employee->id, 'type' => EmployeeRequest::TYPE_FIELD_WORK, 'status' => 'approved',
            'starts_on' => today()->toDateString(), 'ends_on' => today()->toDateString(), 'place' => 'Client HQ', 'reason' => 'Installation',
        ]);

        $this->checkIn(['method' => 'auto', 'is_mocked' => 1])->assertStatus(403)->assertJsonPath('code', 'mock_location');
        $this->checkIn(['method' => 'auto', 'accuracy' => 200])->assertStatus(422)->assertJsonPath('code', 'low_accuracy');
        $this->checkIn(['method' => 'auto'], metersNorth: 500)->assertStatus(422)->assertJsonPath('code', 'outside_area');
        $this->assertSame(0, Attendance::count());
    }

    public function test_repeated_client_request_id_returns_saved_result(): void
    {
        $first = $this->checkIn(['client_request_id' => 'req-in-1'], photo: true)->assertCreated();
        $again = $this->checkIn(['client_request_id' => 'req-in-1'], photo: true)->assertOk();

        $this->assertSame($first->json('attendance.id'), $again->json('attendance.id'));
        $this->assertSame(1, AttendanceEvent::where('type', 'check_in')->count());

        $this->travelTo(now()->setTime(16, 5));
        $out = fn () => $this->post('/api/v1/attendance/check-out', $this->position(0, ['client_request_id' => 'req-out-1']), $this->headers);
        $out()->assertOk();
        $out()->assertOk()->assertJsonPath('attendance.id', $first->json('attendance.id'));
        $this->assertSame(1, AttendanceEvent::where('type', 'check_out')->count());
    }

    public function test_me_exposes_settings_window_and_signed_clock(): void
    {
        $this->employee->update(['check_in_photo_kind' => 'office']);

        $me = $this->getJson('/api/v1/me', $this->headers)->assertOk()
            ->assertJsonPath('settings.attendance_mode', 'manual')
            ->assertJsonPath('settings.check_in_photo', 'office')
            ->assertJsonPath('settings.offline_check_in', false);

        $opens = now()->setTime(8, 0)->subMinutes(config('attendance.early_check_in_minutes'));
        $this->assertSame($opens->toIso8601String(), $me->json('shift.check_in_opens_at'));

        $clock = $me->json('clock');
        $this->assertSame(hash_hmac('sha256', $clock['server_time'].'|'.$this->employee->id, config('app.key')), $clock['token']);

        $this->checkIn(photo: true)->assertCreated()->assertJsonStructure(['clock' => ['server_time', 'token']]);
    }
}
