<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Department;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkLocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AdminApi;
use Tests\TestCase;

class ReportsAndStatsTest extends TestCase
{
    use AdminApi, RefreshDatabase;

    private User $employee;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();
        // Wednesday 3 June 2026, 12:00: Mon 1 and Tue 2 are past work days.
        $this->travelTo(now()->setDate(2026, 6, 3)->setTime(12, 0));
        $office = WorkLocation::create(['name' => 'Office', 'latitude' => 32.8872, 'longitude' => 13.1913, 'radius_meters' => 150, 'is_active' => true]);
        $shift = Shift::create(['name' => 'Day', 'start_time' => '08:00', 'end_time' => '16:00', 'grace_minutes' => 15, 'work_days' => [1, 2, 3, 4, 5]]);
        $this->employee = User::factory()->create(['name' => 'سارة علي', 'employee_code' => 'E1', 'work_location_id' => $office->id, 'shift_id' => $shift->id]);

        foreach ([[1, '08:00', '17:30', 0, 90], [3, '08:40', null, 40, 0]] as [$d, $in, $out, $late, $ot]) {
            Attendance::create([
                'user_id' => $this->employee->id, 'shift_id' => $shift->id, 'work_location_id' => $office->id,
                'work_date' => "2026-06-0{$d}", 'check_in_at' => "2026-06-0{$d} {$in}", 'check_out_at' => $out ? "2026-06-0{$d} {$out}" : null,
                'check_in_lat' => 1, 'check_in_lng' => 1, 'status' => $late ? 'late' : 'on_time', 'late_minutes' => $late,
                'worked_minutes' => $out ? 570 : null, 'overtime_minutes' => $ot,
            ]);
        }

        $token = $this->postJson('/api/v1/auth/login', ['login' => 'E1', 'password' => 'password', 'device_uid' => 'p1'])->json('token');
        $this->headers = ['Authorization' => 'Bearer '.$token, 'X-Device-Id' => 'p1'];
    }

    public function test_stats_for_the_month(): void
    {
        $r = $this->getJson('/api/v1/stats?month=2026-06', $this->headers)->assertOk();

        $r->assertJsonPath('totals.scheduled', 3)
            ->assertJsonPath('totals.present', 2)
            ->assertJsonPath('totals.absent', 1)     // Tuesday
            ->assertJsonPath('totals.late_days', 1)
            ->assertJsonPath('totals.overtime_minutes', 90)
            ->assertJsonPath('days.0.status', 'present')
            ->assertJsonPath('days.1.status', 'absent')
            ->assertJsonPath('days.3.status', 'upcoming');

        // The PDF link works without the API token and is refused once tampered with.
        $url = $r->json('pdf_url');
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(str_replace('2026-06', '2026-05', $url))->assertForbidden();
    }

    public function test_monthly_report_exports(): void
    {
        $admin = User::factory()->admin()->create();
        $this->adminApi('GET', 'reports/monthly?month=2026-06', [], $admin)->assertOk()
            ->assertJsonPath('month', '2026-06')
            ->assertJsonPath('data.0.user.name', 'سارة علي')
            ->assertJsonPath('data.0.totals.late_days', 1);

        $xlsx = $this->adminApi('GET', 'reports/monthly?month=2026-06&export=xlsx', [] , $admin)->assertOk();
        $this->assertStringContainsString('spreadsheetml', $xlsx->headers->get('Content-Type'));

        $pdf = $this->adminApi('GET', 'reports/monthly?month=2026-06&export=pdf', [] , $admin)->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $this->adminApi('GET', 'reports/attendance?from=2026-06-01&to=2026-06-30&export=xlsx', [], $admin)->assertOk();
        $this->adminApi('GET', 'reports/attendance?from=2026-06-01&to=2026-06-30', [], $admin)->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('summary.late_days', 1)
            ->assertJsonPath('summary.overtime_minutes', 90);
    }

    public function test_change_password(): void
    {
        $this->putJson('/api/v1/me/password', ['current_password' => 'wrong', 'password' => 'new-secret-1', 'password_confirmation' => 'new-secret-1'], $this->headers)
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->putJson('/api/v1/me/password', ['current_password' => 'password', 'password' => 'new-secret-1', 'password_confirmation' => 'new-secret-1'], $this->headers)
            ->assertOk();

        $this->postJson('/api/v1/auth/login', ['login' => 'E1', 'password' => 'new-secret-1', 'device_uid' => 'p1'])->assertOk();
    }

    public function test_team_view_is_for_managers_only(): void
    {
        $this->getJson('/api/v1/team', $this->headers)->assertForbidden();
        $this->app['auth']->forgetGuards();

        $manager = User::factory()->create(['employee_code' => 'M1']);
        $dept = Department::create(['name' => 'Ops', 'manager_id' => $manager->id]);
        $this->employee->update(['department_id' => $dept->id]);
        $token = $this->postJson('/api/v1/auth/login', ['login' => 'M1', 'password' => 'password', 'device_uid' => 'm1'])->json('token');

        $this->getJson('/api/v1/team', ['Authorization' => 'Bearer '.$token, 'X-Device-Id' => 'm1'])
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.status', 'late')->assertJsonPath('data.0.check_in', '08:40');
    }
}
