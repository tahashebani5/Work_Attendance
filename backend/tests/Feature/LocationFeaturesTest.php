<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkLocation;
use App\Services\KioskCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\AdminApi;
use Tests\TestCase;

class LocationFeaturesTest extends TestCase
{
    use AdminApi, RefreshDatabase;

    private const LAT = 32.8872;

    private const LNG = 13.1913;

    private WorkLocation $office;

    private User $admin;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo(now()->startOfWeek()->setTime(8, 0));
        $this->office = WorkLocation::create(['name' => 'Office', 'latitude' => self::LAT, 'longitude' => self::LNG, 'radius_meters' => 150, 'is_active' => true]);
        $shift = Shift::create(['name' => 'Day', 'start_time' => '08:00', 'end_time' => '16:00', 'grace_minutes' => 15, 'work_days' => [1, 2, 3, 4, 5, 6, 7]]);
        User::factory()->create(['employee_code' => 'E1', 'work_location_id' => $this->office->id, 'shift_id' => $shift->id]);
        $this->admin = User::factory()->admin()->create();
    }

    private function login(): array
    {
        $this->app['auth']->forgetGuards();
        $token = $this->postJson('/api/v1/auth/login', ['login' => 'E1', 'password' => 'password', 'device_uid' => 'p1', 'is_rooted' => true])->json('token');

        return ['Authorization' => 'Bearer '.$token, 'X-Device-Id' => 'p1', 'Accept' => 'application/json'];
    }

    private function checkIn(array $headers, float $lat, array $extra = [])
    {
        return $this->post('/api/v1/attendance/check-in', ['latitude' => $lat, 'longitude' => self::LNG, 'accuracy' => 10, 'selfie' => UploadedFile::fake()->image('s.jpg')] + $extra, $headers);
    }

    public function test_admin_draws_a_polygon_and_wifi_list(): void
    {
        $d = 0.0005;
        $this->adminApi('PUT', "locations/{$this->office->id}", [
            'name' => 'Office', 'latitude' => 1, 'longitude' => 1, 'radius_meters' => 150, 'is_active' => 1, 'shape' => 'polygon',
            'polygon' => json_encode([[self::LAT - $d, self::LNG - $d], [self::LAT - $d, self::LNG + $d], [self::LAT + $d, self::LNG + $d], [self::LAT + $d, self::LNG - $d]]),
            'wifi_bssids' => "AA:BB:CC:DD:EE:01\naa:bb:cc:dd:ee:02", 'require_wifi' => 1,
        ])->assertSuccessful();

        $area = $this->office->fresh();
        $this->assertTrue($area->hasPolygon());
        $this->assertEqualsWithDelta(self::LAT, $area->latitude, 0.00001); // center moved to the shape
        $this->assertSame(['aa:bb:cc:dd:ee:01', 'aa:bb:cc:dd:ee:02'], $area->bssids());

        $this->adminApi('PUT', "locations/{$this->office->id}", [
            'name' => 'Office', 'latitude' => 1, 'longitude' => 1, 'radius_meters' => 150, 'shape' => 'polygon', 'polygon' => '[[1,1],[2,2]]',
        ])->assertJsonValidationErrors('polygon');
    }

    public function test_office_wifi_is_required_when_switched_on(): void
    {
        $this->office->update(['wifi_bssids' => 'aa:bb:cc:dd:ee:01', 'require_wifi' => true]);
        $headers = $this->login();

        $this->checkIn($headers, self::LAT)->assertStatus(422)->assertJsonPath('code', 'wrong_wifi');
        $this->checkIn($headers, self::LAT, ['wifi_bssid' => 'AA:BB:CC:DD:EE:01'])->assertCreated();
        $this->assertTrue(\App\Models\Device::sole()->is_rooted);
    }

    public function test_qr_kiosk_check_in(): void
    {
        $this->adminApi('POST', "locations/{$this->office->id}/kiosk")->assertOk()->assertJsonPath('data.has_kiosk', true);
        $token = $this->office->fresh()->kiosk_token;
        $this->assertNotNull($token);

        $this->get("/kiosk/{$token}")->assertOk()->assertSee('<svg', false);
        $this->getJson("/kiosk/{$token}/code")->assertOk()->assertJsonStructure(['svg', 'next_in']);
        $this->get('/kiosk/'.str_repeat('x', 40))->assertNotFound();

        $code = app(KioskCode::class)->current($this->office->fresh());
        $headers = $this->login();

        // A forged code is refused; the real one works even with GPS far from the office.
        $this->checkIn($headers, self::LAT + 0.05, ['qr_code' => substr($code, 0, -1).(str_ends_with($code, '0') ? '1' : '0')])->assertStatus(422)->assertJsonPath('code', 'invalid_qr');
        $this->checkIn($headers, self::LAT + 0.05, ['qr_code' => $code])->assertCreated();
        $this->assertSame('qr', Attendance::sole()->check_in_method);

        // Codes expire after a minute.
        $this->assertNull(app(KioskCode::class)->verify($code, time() + 90));
    }

    public function test_rooted_phones_can_be_blocked(): void
    {
        config(['attendance.block_rooted_devices' => true]);

        $this->checkIn($this->login(), self::LAT)->assertForbidden()->assertJsonPath('code', 'rooted_device');
    }
}
