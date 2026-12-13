<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceEvent;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AttendanceSetup;
use Tests\TestCase;

class OnBehalfTest extends TestCase
{
    use AttendanceSetup, RefreshDatabase;

    private const REASON = 'نسي الموظف هاتفه في المنزل';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfWeek()->setTime(8, 5));
        $this->setUpAttendance();
        $this->admin = User::factory()->admin()->create(['name' => 'Head Admin']);
    }

    private function onBehalf(array $data, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->admin)->post("/admin/employees/{$this->employee->id}/on-behalf", $data);
    }

    public function test_admin_checks_in_on_behalf_with_reason(): void
    {
        $this->onBehalf(['action' => 'check_in', 'reason' => self::REASON])->assertSessionHasNoErrors();

        $day = $this->employee->attendances()->sole();
        $this->assertSame('on_behalf', $day->check_in_method);
        $this->assertSame($this->admin->id, $day->check_in_by);

        $event = AttendanceEvent::sole();
        $this->assertSame([$this->admin->id, self::REASON, 'on_behalf'], [$event->actor_id, $event->reason, $event->method]);

        $log = AuditLog::orderByDesc('seq')->first();
        $this->assertSame(['checked_in_on_behalf', self::REASON, 'Head Admin'], [$log->action, $log->reason, $log->actor_name]);
    }

    public function test_reason_is_required_and_whitespace_is_rejected(): void
    {
        $this->onBehalf(['action' => 'check_in', 'reason' => ''])->assertSessionHasErrors('reason');
        $this->onBehalf(['action' => 'check_in', 'reason' => '            '])->assertSessionHasErrors('reason');

        $this->assertSame(0, Attendance::count());
    }

    public function test_future_time_is_rejected(): void
    {
        $this->onBehalf(['action' => 'check_in', 'reason' => self::REASON, 'at' => now()->addHour()->format('Y-m-d H:i')])
            ->assertSessionHasErrors('at');

        $this->assertSame(0, Attendance::count());
    }

    public function test_manager_cannot_record_on_behalf(): void
    {
        $manager = User::factory()->create();
        $this->employee->update(['department_id' => Department::create(['name' => 'Ops', 'manager_id' => $manager->id])->id]);

        $this->onBehalf(['action' => 'check_in', 'reason' => self::REASON], $manager)->assertForbidden();
    }

    public function test_on_behalf_check_out_resolves_missing_day(): void
    {
        $this->apiCheckIn($this->login())->assertCreated();
        $this->travelTo(now()->setTime(18, 1));
        $this->artisan('attendance:missing-checkouts')->assertSuccessful();

        $this->travelTo(now()->addDay()->setTime(9, 0));
        $this->onBehalf(['action' => 'check_out', 'reason' => self::REASON, 'at' => now()->subDay()->setTime(16, 0)->format('Y-m-d H:i')])
            ->assertSessionHasNoErrors();

        $day = $this->employee->attendances()->sole();
        $this->assertFalse($day->check_out_missing);
        $this->assertSame($this->admin->id, $day->check_out_by);
        $this->assertSame('on_behalf', $day->check_out_method);
        $this->assertSame(475, $day->worked_minutes);
        $this->assertSame(0, $day->early_leave_minutes);
    }

    public function test_on_behalf_check_out_closes_the_day_the_time_belongs_to(): void
    {
        $headers = $this->login();
        foreach ([0, 1] as $offset) {
            $this->travelTo(now()->startOfWeek()->addDays($offset)->setTime(8, 5));
            $this->apiCheckIn($headers)->assertCreated();
            $this->travelTo(now()->setTime(18, 1));
            $this->artisan('attendance:missing-checkouts')->assertSuccessful();
        }

        $monday = now()->startOfWeek();
        $this->onBehalf(['action' => 'check_out', 'reason' => self::REASON, 'at' => $monday->copy()->setTime(16, 0)->format('Y-m-d H:i')])
            ->assertSessionHasNoErrors();

        $days = $this->employee->attendances()->orderBy('check_in_at')->get();
        $this->assertSame([false, true], $days->pluck('check_out_missing')->all());
        $this->assertSame($monday->copy()->setTime(16, 0)->toDateTimeString(), $days[0]->check_out_at->toDateTimeString());
    }

    public function test_check_out_before_check_in_time_is_rejected(): void
    {
        $this->apiCheckIn($this->login())->assertCreated();

        $this->onBehalf(['action' => 'check_out', 'reason' => self::REASON, 'at' => now()->setTime(7, 0)->format('Y-m-d H:i')])
            ->assertSessionHasErrors('at');

        $this->assertNull($this->employee->attendances()->sole()->check_out_at);
    }

    public function test_employee_page_has_the_on_behalf_form(): void
    {
        $this->actingAs($this->admin)->get("/admin/employees/{$this->employee->id}/edit")
            ->assertOk()
            ->assertSee(__('Record attendance on behalf'))
            ->assertSee(route('admin.on-behalf.store', $this->employee), false);
    }

    public function test_report_shows_on_behalf_badge_with_admin_name(): void
    {
        $this->onBehalf(['action' => 'check_in', 'reason' => self::REASON])->assertSessionHasNoErrors();
        $range = '?from='.today()->toDateString().'&to='.today()->addDay()->toDateString();

        $this->actingAs($this->admin)->get('/admin/reports'.$range)
            ->assertOk()
            ->assertSee(__('On behalf').' · Head Admin');

        $this->actingAs($this->admin)->get('/admin/reports'.$range.'&export=xlsx')->assertOk();
    }
}
