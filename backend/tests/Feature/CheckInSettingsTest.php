<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CheckInSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const REASON = 'المكتب يطلب صورة المقر بدل السيلفي';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
    }

    private function settings(array $data)
    {
        return $this->actingAs($this->admin)->put('/admin/settings', $data + [
            'attendance_mode' => 'manual', 'check_in_photo' => 'required', 'check_in_photo_kind' => 'selfie', 'offline_check_in' => 'off',
        ]);
    }

    public function test_defaults(): void
    {
        $this->assertSame('manual', Setting::attendanceMode());
        $this->assertSame('selfie', User::factory()->create()->checkInPhotoRule());
        $this->assertFalse(Setting::offlineAllowed());
        $this->actingAs($this->admin)->get('/admin/settings')->assertOk()->assertSee(__('Allow offline check-in'));
    }

    public function test_admin_changes_settings_with_reason_and_each_change_is_logged(): void
    {
        $this->settings(['check_in_photo_kind' => 'office', 'offline_check_in' => 'on', 'reason' => self::REASON])->assertSessionHasNoErrors();

        $this->assertSame('office', Setting::get(Setting::CHECK_IN_PHOTO_KIND));
        $this->assertTrue(Setting::offlineAllowed());

        $logs = AuditLog::where('action', 'setting_changed')->orderBy('seq')->get();
        $this->assertCount(2, $logs);
        $this->assertSame([self::REASON, self::REASON], $logs->pluck('reason')->all());
        $this->assertSame(['check_in_photo_kind' => ['selfie', 'office']], $logs[0]->changes);
        $this->assertSame(['offline_check_in' => ['off', 'on']], $logs[1]->changes);
    }

    public function test_reason_required_and_spaces_rejected(): void
    {
        $this->settings(['check_in_photo_kind' => 'office'])->assertSessionHasErrors('reason');
        $this->settings(['check_in_photo_kind' => 'office', 'reason' => '              '])->assertSessionHasErrors('reason');

        $this->assertSame('selfie', Setting::get(Setting::CHECK_IN_PHOTO_KIND, 'selfie'));
        $this->assertSame(0, AuditLog::where('action', 'setting_changed')->count());
    }

    public function test_employee_override_beats_default(): void
    {
        $employee = User::factory()->create(['check_in_photo' => 'off']);
        $this->assertNull($employee->checkInPhotoRule());

        Setting::put(Setting::CHECK_IN_PHOTO, 'off', 'Photos are not needed any more');
        $employee->update(['check_in_photo' => 'required', 'check_in_photo_kind' => 'office']);
        $this->assertSame('office', $employee->fresh()->checkInPhotoRule());
        $this->assertNull(User::factory()->create()->checkInPhotoRule());
    }

    public function test_auto_mode_means_no_photo(): void
    {
        Setting::put(Setting::ATTENDANCE_MODE, 'auto', 'Trying automatic check-in');

        $this->assertNull(User::factory()->create()->checkInPhotoRule());
        $this->assertNull(User::factory()->create(['check_in_photo' => 'required'])->checkInPhotoRule());
    }

    public function test_bulk_change_updates_selected_employees_only_and_logs_each(): void
    {
        [$a, $b, $c] = User::factory()->count(3)->create()->all();

        $this->actingAs($this->admin)->post('/admin/employees/photo-rule', [
            'employee_ids' => [$a->id, $b->id], 'check_in_photo' => 'off', 'check_in_photo_kind' => 'default', 'reason' => self::REASON,
        ])->assertSessionHasNoErrors();

        $this->assertSame(['off', 'off', null], [$a->fresh()->check_in_photo, $b->fresh()->check_in_photo, $c->fresh()->check_in_photo]);
        $this->assertSame(2, AuditLog::where('action', 'photo_rule_changed')->where('reason', self::REASON)->count());

        $this->actingAs($this->admin)->post('/admin/employees/photo-rule', [
            'employee_ids' => [$a->id], 'check_in_photo' => 'default', 'check_in_photo_kind' => 'default', 'reason' => self::REASON,
        ])->assertSessionHasNoErrors();
        $this->assertNull($a->fresh()->check_in_photo);
    }

    public function test_employee_list_shows_rule_and_bulk_bar(): void
    {
        $employee = User::factory()->create(['check_in_photo_kind' => 'office']);

        $this->actingAs($this->admin)->get('/admin/employees')->assertOk()
            ->assertSee(route('admin.employees.photo-rule'), false)
            ->assertSee(__('Office photo'));

        $this->actingAs($this->admin)->get("/admin/employees/{$employee->id}/edit")->assertOk()->assertSee(__('Photo at check-in'));
    }

    public function test_manager_cannot_change_settings_or_bulk(): void
    {
        $manager = User::factory()->create();
        Department::create(['name' => 'Ops', 'manager_id' => $manager->id]);

        $this->actingAs($manager)->put('/admin/settings', ['attendance_mode' => 'auto', 'reason' => self::REASON])->assertForbidden();
        $this->actingAs($manager)->post('/admin/employees/photo-rule', ['employee_ids' => [$manager->id], 'check_in_photo' => 'off', 'reason' => self::REASON])->assertForbidden();
    }
}
