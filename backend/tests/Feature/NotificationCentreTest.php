<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\AreaExit;
use App\Models\Attendance;
use App\Models\User;
use App\Models\WorkLocation;
use App\Services\PushNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AdminApi;
use Tests\TestCase;

class NotificationCentreTest extends TestCase
{
    use AdminApi, RefreshDatabase;

    private User $employee;

    private WorkLocation $office;

    protected function setUp(): void
    {
        parent::setUp();

        $this->office = WorkLocation::create(['name' => 'Office', 'latitude' => 32.8872, 'longitude' => 13.1913, 'radius_meters' => 150, 'is_active' => true]);
        $this->employee = User::factory()->create(['employee_code' => 'E1', 'work_location_id' => $this->office->id]);
    }

    private function login(): array
    {
        $token = $this->postJson('/api/v1/auth/login', [
            'login' => 'E1', 'password' => 'password', 'device_uid' => 'phone-1', 'platform' => 'android',
        ])->assertOk()->json('token');

        return ['Authorization' => 'Bearer '.$token, 'X-Device-Id' => 'phone-1'];
    }

    private function notify(User $user, string $type = 'signal_lost', array $data = []): AppNotification
    {
        return app(PushNotifier::class)->toUser($user, 'Title', 'Body', ['type' => $type] + $data);
    }

    public function test_every_push_is_saved_even_without_a_device(): void
    {
        $notification = $this->notify($this->employee);

        $this->assertSame(1, AppNotification::count());
        $this->assertSame('signal_lost', $notification->type);
        $this->assertSame($this->employee->id, $notification->user_id);
        $this->assertNull($notification->read_at);
    }

    public function test_exit_review_saves_decision_and_note(): void
    {
        $attendance = Attendance::create([
            'user_id' => $this->employee->id, 'work_date' => today(), 'check_in_at' => now()->subHour(),
            'check_in_lat' => 32.8872, 'check_in_lng' => 13.1913,
        ]);
        $exit = AreaExit::create([
            'user_id' => $this->employee->id, 'attendance_id' => $attendance->id, 'exited_at' => now()->setTime(10, 30),
            'reason' => 'Bank', 'status' => AreaExit::STATUS_PENDING_REVIEW,
        ]);

        $this->adminApi('POST', "exits/{$exit->id}/review", ['decision' => 'rejected', 'review_note' => 'Too long'], User::factory()->admin()->create())
            ->assertOk();

        $notification = AppNotification::sole();
        $this->assertSame('exit_reviewed', $notification->type);
        $this->assertSame('rejected', $notification->data['decision']);
        $this->assertSame('Too long', $notification->data['note']);
        $this->assertSame('10:30', $notification->data['exit_time']);
        $this->assertSame($exit->id, $notification->data['area_exit_id']);
    }

    public function test_old_notifications_are_pruned(): void
    {
        $old = $this->notify($this->employee);
        $old->forceFill(['created_at' => now()->subDays(91)])->save();
        $this->notify($this->employee);

        $this->artisan('model:prune', ['--model' => [AppNotification::class]])->assertSuccessful();

        $this->assertSame(1, AppNotification::count());
    }

    public function test_list_shows_only_own_recent_notifications(): void
    {
        $headers = $this->login();

        $this->notify($this->employee, 'selfie_request', ['selfie_request_id' => 7, 'minutes' => 5]);
        $this->notify($this->employee)->forceFill(['created_at' => now()->subDays(31)])->save();
        $this->notify(User::factory()->create());

        $this->getJson('/api/v1/notifications', $headers)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', 'selfie_request')
            ->assertJsonPath('data.0.data.selfie_request_id', 7)
            ->assertJsonPath('data.0.read', false)
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('meta.last_page', 1);
    }

    public function test_read_all_clears_unread_count(): void
    {
        $headers = $this->login();
        $this->notify($this->employee);
        $this->notify($this->employee);

        $this->getJson('/api/v1/me', $headers)->assertJsonPath('unread_notifications', 2);

        $this->postJson('/api/v1/notifications/read-all', [], $headers)->assertOk()->assertJsonPath('unread_count', 0);

        $this->getJson('/api/v1/me', $headers)->assertJsonPath('unread_notifications', 0);
        $this->assertSame(0, AppNotification::whereNull('read_at')->count());
    }

    public function test_announcement_reaches_only_active_employees_of_that_area(): void
    {
        $otherArea = WorkLocation::create(['name' => 'Branch', 'latitude' => 32.9, 'longitude' => 13.2, 'radius_meters' => 150, 'is_active' => true]);
        $elsewhere = User::factory()->create(['work_location_id' => $otherArea->id]);
        $inactive = User::factory()->create(['work_location_id' => $this->office->id, 'is_active' => false]);

        $this->adminApi('POST', 'announcements', ['title' => 'Office closed', 'body' => 'Closed on Thursday.', 'work_location_id' => $this->office->id], User::factory()->admin()->create())
            ->assertCreated()->assertJsonPath('recipients', 1);

        $notification = AppNotification::sole();
        $this->assertSame($this->employee->id, $notification->user_id);
        $this->assertSame('announcement', $notification->type);
        $this->assertSame('Office closed', $notification->title);
        $this->assertSame('Closed on Thursday.', $notification->body);
        $this->assertNotNull($notification->announcement_id);
        $this->assertSame(0, AppNotification::whereIn('user_id', [$elsewhere->id, $inactive->id])->count());
    }

    public function test_announcement_to_everyone_and_page_shows_read_count(): void
    {
        $second = User::factory()->create();
        $admin = User::factory()->admin()->create();

        $this->adminApi('POST', 'announcements', ['title' => 'Eid holiday', 'body' => 'Enjoy!', 'work_location_id' => ''], $admin)
            ->assertCreated();

        $this->assertSame(2, AppNotification::count());
        $this->assertSame(0, AppNotification::where('user_id', $admin->id)->count());
        AppNotification::where('user_id', $second->id)->update(['read_at' => now()]);

        $this->adminApi('GET', 'announcements', [], $admin)
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Eid holiday')
            ->assertJsonPath('data.0.read_count', 1)
            ->assertJsonPath('data.0.recipients_count', 2);
    }

    public function test_announcement_needs_title_and_message(): void
    {
        $this->adminApi('POST', 'announcements', ['title' => '', 'body' => ''], User::factory()->admin()->create())
            ->assertJsonValidationErrors(['title', 'body']);

        $this->assertSame(0, AppNotification::count());
    }
}
