<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkLocation;
use App\Services\FaceMatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\AdminApi;
use Tests\TestCase;

class FaceMatchTest extends TestCase
{
    use AdminApi, RefreshDatabase;

    public function test_admin_uploads_reference_photo_and_check_in_selfie_gets_a_score(): void
    {
        Storage::fake('local');
        config(['attendance.face_match.driver' => 'http', 'attendance.face_match.http_url' => 'https://faces.test/compare']);
        Http::fake(['faces.test/*' => Http::response(['score' => 42.4])]);
        $this->travelTo(now()->startOfWeek()->setTime(8, 0));

        $office = WorkLocation::create(['name' => 'Office', 'latitude' => 32.8872, 'longitude' => 13.1913, 'radius_meters' => 150, 'is_active' => true]);
        $shift = Shift::create(['name' => 'Day', 'start_time' => '08:00', 'end_time' => '16:00', 'grace_minutes' => 15, 'work_days' => [1, 2, 3, 4, 5, 6, 7]]);
        $employee = User::factory()->create(['employee_code' => 'E1', 'work_location_id' => $office->id, 'shift_id' => $shift->id]);
        $admin = User::factory()->admin()->create();

        // The dashboard sends the employee form as multipart POST, with the reference photo.
        $this->adminApi('POST', "employees/{$employee->id}", [
            'name' => $employee->name, 'email' => $employee->email, 'annual_leave_days' => 21, 'is_active' => 1,
            'work_location_id' => $office->id, 'shift_id' => $shift->id,
            'face_photo' => UploadedFile::fake()->image('me.jpg'),
        ], $admin, multipart: true)->assertOk();
        $this->assertNotNull($employee->fresh()->face_photo_path);
        $this->app['auth']->forgetGuards();

        $token = $this->postJson('/api/v1/auth/login', ['login' => 'E1', 'password' => 'password', 'device_uid' => 'p1'])->json('token');
        $this->post('/api/v1/attendance/check-in', [
            'latitude' => 32.8872, 'longitude' => 13.1913, 'accuracy' => 10, 'selfie' => UploadedFile::fake()->image('s.jpg'),
        ], ['Authorization' => 'Bearer '.$token, 'X-Device-Id' => 'p1', 'Accept' => 'application/json'])->assertCreated();

        // The score is computed after the response is sent.
        $this->app->terminate();
        $this->assertSame(42.4, Attendance::sole()->check_in_face_score);

        $this->app['auth']->forgetGuards();
        $this->adminApi('GET', 'reports/attendance/'.Attendance::sole()->id, [], $admin)->assertOk()->assertJsonPath('data.check_in.face_score', 42.4);
    }

    public function test_matching_is_off_by_default(): void
    {
        $this->assertFalse(app(FaceMatcher::class)->enabled());
        $this->assertNull(app(FaceMatcher::class)->compare('a.jpg', 'b.jpg'));
    }
}
