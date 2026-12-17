<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AdminApi;
use Tests\Concerns\AttendanceSetup;
use Tests\TestCase;

/** The admin dashboard's home page data (GET /api/v1/admin/overview). */
class DashboardTest extends TestCase
{
    use AdminApi, AttendanceSetup, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $day = CarbonImmutable::now()->startOfWeek();
        $this->travelTo($day->setTime(7, 0));
        $this->setUpAttendance();
        $this->admin = User::factory()->admin()->create();
        $headers = $this->login();
        $this->travelTo($day->setTime(8, 20));
        $this->apiCheckIn($headers)->assertCreated();
        $this->travelTo($day->setTime(10, 42));
    }

    public function test_headline_counts_who_is_here(): void
    {
        $this->adminApi('GET', 'overview')->assertOk()
            ->assertJsonPath('stats.present', 1)
            ->assertJsonPath('stats.scheduled', 1)
            ->assertJsonPath('stats.attendance_rate', 100)
            ->assertJsonPath('counts.inside', 1)
            ->assertJsonPath('rows.0.state', 'inside');
    }

    public function test_arrivals_and_main_shift(): void
    {
        $r = $this->adminApi('GET', 'overview')->assertOk()
            ->assertJsonPath('shift.start', '08:00')
            ->assertJsonPath('shift.end', '16:00')
            ->assertJsonPath('shift.grace_until', '08:15')
            ->assertJsonPath('arrivals.0.name', 'Employee One')
            ->assertJsonPath('arrivals.0.late', true);

        $this->assertStringContainsString('T08:20:00', $r->json('arrivals.0.at'));
        $this->assertSame('late_check_in', $r->json('activity.0.type'));
    }

    public function test_badges_and_lookups(): void
    {
        $this->adminApi('GET', 'badges')->assertOk()->assertJsonStructure(['requests', 'exits', 'devices', 'offline']);
        $this->adminApi('GET', 'lookups')->assertOk()
            ->assertJsonPath('employees.0.name', 'Employee One')
            ->assertJsonStructure(['departments', 'locations', 'shifts', 'policies', 'managers', 'timezone']);
    }

    public function test_admin_sign_in_returns_a_token_and_phone_tokens_cannot_open_the_admin_api(): void
    {
        $this->app['auth']->forgetGuards(); // the phone login of setUp()
        $token = $this->postJson('/api/v1/admin/auth/login', ['email' => $this->admin->email, 'password' => 'password'])
            ->assertOk()->assertJsonPath('user.is_admin', true)->json('token');
        $this->getJson('/api/v1/admin/auth/me', ['Authorization' => 'Bearer '.$token])->assertOk()->assertJsonPath('user.id', $this->admin->id);
        $this->app['auth']->forgetGuards();

        // Wrong password.
        $this->postJson('/api/v1/admin/auth/login', ['email' => $this->admin->email, 'password' => 'nope'])->assertUnprocessable()->assertJsonValidationErrors('email');

        // A token from the phone login (even an admin's) is refused by the admin API.
        $phoneToken = $this->admin->createToken('some-phone-id')->plainTextToken;
        $this->getJson('/api/v1/admin/overview', ['Authorization' => 'Bearer '.$phoneToken])->assertForbidden();
        $this->app['auth']->forgetGuards();

        // No token at all.
        $this->getJson('/api/v1/admin/overview')->assertUnauthorized();
    }

    public function test_sign_out_removes_the_token(): void
    {
        $this->app['auth']->forgetGuards(); // the phone login of setUp()
        $token = $this->postJson('/api/v1/admin/auth/login', ['email' => $this->admin->email, 'password' => 'password'])->json('token');
        $this->postJson('/api/v1/admin/auth/logout', [], ['Authorization' => 'Bearer '.$token])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/admin/overview', ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
    }
}
