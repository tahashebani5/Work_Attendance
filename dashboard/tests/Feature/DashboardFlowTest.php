<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The dashboard only talks to the backend API: these tests fake the API and check the pages and forms. */
class DashboardFlowTest extends TestCase
{
    private const API = 'http://api.test/api/v1/admin/';

    public function test_guests_go_to_the_sign_in_page(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('مصلحة السجل التجاري')->assertSee('images/logo.png');
    }

    public function test_sign_in_keeps_the_api_token_in_the_session(): void
    {
        Http::fake([self::API.'auth/login' => Http::response([
            'token' => '7|abc', 'expires_at' => now()->addHours(12)->toIso8601String(),
            'user' => ['id' => 1, 'name' => 'Admin', 'is_admin' => true, 'is_manager' => false],
        ])]);

        $this->post('/login', ['email' => 'admin@example.com', 'password' => 'password'])
            ->assertRedirect('/dashboard')
            ->assertSessionHas('api_token', '7|abc');

        Http::assertSent(fn (Request $r) => $r->url() === self::API.'auth/login' && $r['email'] === 'admin@example.com' && $r->hasHeader('Accept-Language', 'ar'));
    }

    public function test_wrong_password_shows_the_api_message(): void
    {
        Http::fake([self::API.'auth/login' => Http::response(['message' => 'x', 'errors' => ['email' => ['البريد الإلكتروني أو كلمة المرور غير صحيحة.']]], 422)]);

        $this->from('/login')->post('/login', ['email' => 'a@b.c', 'password' => 'nope'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => 'البريد الإلكتروني أو كلمة المرور غير صحيحة.']);
    }

    public function test_server_down_shows_a_clear_page(): void
    {
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('refused'));

        $this->signedIn()->get('/employees')->assertStatus(503)->assertSee('تعذّر الاتصال بخادم النظام');
    }

    public function test_expired_token_signs_out(): void
    {
        Http::fake(['*' => Http::response(['message' => 'Unauthenticated.'], 401)]);

        $this->signedIn()->get('/employees')->assertRedirect('/login')->assertSessionMissing('api_token');
    }

    public function test_home_page_shows_todays_numbers(): void
    {
        Http::fake([self::API.'overview*' => Http::response($this->overview())]);

        $this->signedIn()->get('/dashboard')->assertOk()
            ->assertSee('الحاضرون اليوم')
            ->assertSee('أحمد الزوي')
            ->assertSee('داخل المنطقة')
            ->assertSee('images/logo-160.png');

        Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer test-token'));
    }

    public function test_review_form_posts_to_the_api_and_validation_errors_come_back(): void
    {
        Http::fake([
            self::API.'requests/5/review' => Http::response(['message' => 'ok']),
            self::API.'holidays' => Http::response(['message' => 'x', 'errors' => ['name' => ['حقل الاسم مطلوب.']]], 422),
        ]);

        $this->signedIn()->from('/requests')->post('/requests/5/review', ['decision' => 'approved', 'review_note' => 'تمام'])
            ->assertRedirect('/requests')->assertSessionHas('status');
        Http::assertSent(fn (Request $r) => $r->url() === self::API.'requests/5/review' && $r['decision'] === 'approved');

        $this->signedIn()->from('/holidays')->post('/holidays', ['name' => ''])
            ->assertRedirect('/holidays')->assertSessionHasErrors(['name' => 'حقل الاسم مطلوب.']);
    }

    public function test_managers_cannot_open_admin_pages(): void
    {
        $this->signedIn(admin: false)->get('/settings')->assertForbidden()->assertSee('للمسؤولين فقط');
    }

    public function test_export_is_passed_through(): void
    {
        Http::fake([self::API.'reports/attendance*' => Http::response('PK-xlsx-bytes', 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename=attendance.xlsx',
        ])]);

        $this->signedIn()->get('/reports?export=xlsx&from=2026-12-01&to=2026-12-17')->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename=attendance.xlsx');

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'export=xlsx') && str_contains($r->url(), 'from=2026-12-01'));
    }

    private function overview(): array
    {
        return [
            'date' => '2026-12-17', 'now' => '2026-12-17T10:00:00+02:00', 'holiday' => null, 'area_id' => null,
            'locations' => [['id' => 1, 'name' => 'جنزور']],
            'counts' => ['all' => 1, 'inside' => 1, 'outside' => 0, 'signal_lost' => 0, 'late' => 0, 'absent' => 0, 'not_yet' => 0, 'checked_out' => 0, 'on_leave' => 0, 'holiday' => 0, 'day_off' => 0],
            'stats' => ['present' => 1, 'scheduled' => 1, 'attendance_rate' => 100, 'late' => 0, 'avg_late' => 0, 'absent' => 0, 'outside' => 0, 'outside_long' => 0,
                'pending_reviews' => 0, 'pending_requests' => 0, 'missed_selfies' => 0, 'pending_devices' => 0, 'missing_check_outs' => 0, 'offline_pending' => 0],
            'rows' => [[
                'user' => ['id' => 3, 'name' => 'أحمد الزوي', 'employee_code' => 'IT-101', 'job_title' => 'مهندس شبكات', 'department' => 'IT'],
                'state' => 'inside', 'scheduled' => true, 'late' => false, 'late_minutes' => 0,
                'shift' => ['name' => 'صباحي', 'start' => '08:00', 'end' => '14:00'], 'location' => 'جنزور', 'attendance_id' => 9,
                'check_in_at' => '2026-12-17T07:52:00+02:00', 'check_out_at' => null, 'check_in_method' => 'gps', 'worked_minutes' => null, 'exit_minutes' => 0, 'exit_reason' => null,
            ]],
            'escalated' => [], 'map' => null,
            'arrivals' => [['name' => 'أحمد الزوي', 'at' => '2026-12-17T07:52:00+02:00', 'late' => false]],
            'shift' => ['name' => 'صباحي', 'start' => '08:00', 'end' => '14:00', 'grace_until' => '08:15'],
            'activity' => [['at' => '2026-12-17T07:52:00+02:00', 'name' => 'أحمد الزوي', 'type' => 'check_in', 'value' => 0]],
        ];
    }
}
