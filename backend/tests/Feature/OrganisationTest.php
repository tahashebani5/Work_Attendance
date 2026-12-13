<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\AreaExit;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganisationTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $teamMember;

    private User $otherEmployee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manager = User::factory()->create(['name' => 'Mona Manager', 'email' => 'mona@test.com']);
        $finance = Department::create(['name' => 'Finance', 'manager_id' => $this->manager->id]);
        $sales = Department::create(['name' => 'Sales']);
        $this->manager->update(['department_id' => $finance->id]);
        $this->teamMember = User::factory()->create(['name' => 'Tariq Team', 'department_id' => $finance->id]);
        $this->otherEmployee = User::factory()->create(['name' => 'Omar Other', 'department_id' => $sales->id]);
    }

    public function test_manager_can_sign_in_and_sees_only_their_department(): void
    {
        $this->post('/admin/login', ['email' => 'mona@test.com', 'password' => 'password'])->assertRedirect('/admin');

        $this->get('/admin')->assertOk()->assertSee('Tariq Team')->assertDontSee('Omar Other');
        $this->get('/admin/employees')->assertOk()->assertSee('Tariq Team')->assertDontSee('Omar Other');
    }

    public function test_manager_cannot_open_settings_pages(): void
    {
        foreach (['/admin/locations', '/admin/shifts', '/admin/departments', '/admin/holidays', '/admin/audit', '/admin/announcements', "/admin/employees/{$this->teamMember->id}/edit"] as $url) {
            $this->actingAs($this->manager)->get($url)->assertForbidden();
        }
    }

    public function test_manager_cannot_review_another_departments_exit(): void
    {
        $exit = $this->exitFor($this->otherEmployee);

        $this->actingAs($this->manager)->post("/admin/exits/{$exit->id}/review", ['decision' => 'accepted'])->assertNotFound();
        $this->assertSame(AreaExit::STATUS_PENDING_REVIEW, $exit->fresh()->status);
    }

    public function test_plain_employee_cannot_sign_in_to_the_panel(): void
    {
        $this->post('/admin/login', ['email' => $this->teamMember->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_admin_changes_are_logged_without_passwords(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->put("/admin/employees/{$this->teamMember->id}", [
            'name' => 'Tariq Renamed', 'email' => $this->teamMember->email, 'password' => 'new-secret',
            'annual_leave_days' => 25, 'is_active' => 1,
        ])->assertRedirect();

        $log = AuditLog::where('subject_type', 'User')->where('action', 'updated')->sole();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame(['Tariq Team', 'Tariq Renamed'], $log->changes['name']);
        $this->assertSame(['•••', '•••'], $log->changes['password']);
        $this->assertStringNotContainsString('new-secret', json_encode($log->changes));

        $this->actingAs($admin)->get('/admin/audit')->assertOk()->assertSee('Tariq Renamed');
    }

    public function test_long_exit_alerts_the_department_manager(): void
    {
        $exit = $this->exitFor($this->teamMember, open: true);
        $exit->update(['exited_at' => now()->subMinutes(30), 'reminded_at' => now()->subMinutes(20)]);

        $this->artisan('attendance:exits')->assertSuccessful();

        $alert = AppNotification::where('user_id', $this->manager->id)->sole();
        $this->assertSame('team_exit', $alert->type);
        $this->assertSame('Tariq Team', $alert->data['employee']);
        $this->assertNotNull($exit->fresh()->escalated_at);
    }

    private function exitFor(User $user, bool $open = false): AreaExit
    {
        $attendance = Attendance::create(['user_id' => $user->id, 'work_date' => today(), 'check_in_at' => now()->subHours(2), 'check_in_lat' => 1, 'check_in_lng' => 1]);

        return AreaExit::create([
            'user_id' => $user->id, 'attendance_id' => $attendance->id, 'exited_at' => now()->subHour(),
            'returned_at' => $open ? null : now(), 'reason' => $open ? null : 'Bank',
            'status' => $open ? AreaExit::STATUS_OPEN : AreaExit::STATUS_PENDING_REVIEW,
        ]);
    }
}
