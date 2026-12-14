<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AttendanceSetup;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use AttendanceSetup, RefreshDatabase;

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
        $this->actingAs($this->admin)->get('/admin')->assertOk()
            ->assertSee('<section class="kpis"', false)
            ->assertSee('<span class="v num" dir="ltr">1<small> / 1</small></span>', false)
            ->assertSee(__('Here today'));
    }

    public function test_arrivals_timeline_marks_each_check_in_and_the_shift(): void
    {
        $this->actingAs($this->admin)->get('/admin')->assertOk()
            ->assertSee(__('Today\'s arrivals'))
            ->assertSee('class="tick late"', false)
            ->assertSee('title="Employee One 08:20"', false)
            ->assertSee(__('Shift :from to :to, late after :grace', ['from' => '08:00', 'to' => '16:00', 'grace' => '08:15']))
            ->assertSee(__('Now :t', ['t' => '10:42']));
    }

    public function test_decision_list_links_to_each_queue(): void
    {
        $this->actingAs($this->admin)->get('/admin')->assertOk()
            ->assertSee(__('Needs your decision'))
            ->assertSee(__('Offline items to review'))
            ->assertSee(route('admin.offline.index'), false);
    }

    public function test_sidebar_is_grouped(): void
    {
        $this->actingAs($this->admin)->get('/admin')->assertOk()
            ->assertSee('<span class="label">'.__('Today').'</span>', false)
            ->assertSee('<span class="label">'.__('Records').'</span>', false)
            ->assertSee('<span class="label">'.__('Setup').'</span>', false);
    }
}
