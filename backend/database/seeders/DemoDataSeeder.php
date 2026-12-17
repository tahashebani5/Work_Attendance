<?php

namespace Database\Seeders;

use App\Models\AreaExit;
use App\Models\Attendance;
use App\Models\AttendanceEvent;
use App\Models\Department;
use App\Models\Device;
use App\Models\EmployeeRequest;
use App\Models\Holiday;
use App\Models\LocationPing;
use App\Models\SelfieRequest;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkLocation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * OPTIONAL demo data to try the admin dashboard without phones:
 *   php artisan db:seed --class=DemoDataSeeder
 *
 * The IT department of the Commercial Registry (Janzour) with 8 employees and a day of attendance
 * (on time, late, outside the area, absent, on leave), plus things waiting for the admin.
 * Don't run it on the real server. Every demo employee's password is "password".
 */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $today = CarbonImmutable::today();

        // Approximate position in Janzour: move it to the real building in the dashboard (Work areas).
        $office = WorkLocation::firstOrCreate(['name' => 'مصلحة السجل التجاري - جنزور'], [
            'address' => 'جنزور، طرابلس',
            'latitude' => 32.8165000,
            'longitude' => 13.0090000,
            'radius_meters' => 120,
            'is_active' => true,
        ]);

        $shift = Shift::firstOrCreate(['name' => 'الدوام الصباحي'], [
            'start_time' => '08:00',
            'end_time' => '14:00',
            'grace_minutes' => 15,
            'work_days' => [7, 1, 2, 3, 4], // Sunday – Thursday
        ]);

        $manager = User::updateOrCreate(['email' => 'it.manager@sijil.ly'], [
            'name' => 'م. عبدالله الورفلي', 'employee_code' => 'IT-100', 'password' => 'password', 'role' => User::ROLE_EMPLOYEE,
            'job_title' => 'رئيس قسم تقنية المعلومات', 'work_location_id' => $office->id, 'shift_id' => $shift->id, 'is_active' => true,
        ]);
        $it = Department::updateOrCreate(['name' => 'قسم تقنية المعلومات'], ['manager_id' => $manager->id]);
        $manager->update(['department_id' => $it->id]);

        $people = [
            ['IT-101', 'أحمد الزوي', 'مهندس شبكات'],
            ['IT-102', 'سارة بن علي', 'مطورة أنظمة'],
            ['IT-103', 'محمد القماطي', 'فني دعم'],
            ['IT-104', 'فاطمة الترهوني', 'مسؤولة قواعد بيانات'],
            ['IT-105', 'خالد المصراتي', 'فني صيانة'],
            ['IT-106', 'مريم الشريف', 'محللة نظم'],
            ['IT-107', 'يوسف الفيتوري', 'مهندس أمن معلومات'],
        ];

        $employees = collect($people)->map(fn ($p, $i) => User::updateOrCreate(['email' => strtolower($p[0]).'@sijil.ly'], [
            'name' => $p[1], 'employee_code' => $p[0], 'password' => 'password', 'role' => User::ROLE_EMPLOYEE,
            'job_title' => $p[2], 'department_id' => $it->id, 'work_location_id' => $office->id, 'shift_id' => $shift->id,
            'is_active' => true, 'annual_leave_days' => 30, 'phone' => '09'.(1 + $i % 4).'1'.str_pad((string) (234500 + $i * 37), 6, '0', STR_PAD_LEFT),
        ]))->values();

        foreach ($employees->push($manager) as $user) {
            Device::firstOrCreate(['user_id' => $user->id, 'device_uid' => 'demo-'.$user->employee_code], [
                'platform' => $user->id % 2 ? 'android' : 'ios', 'model' => $user->id % 2 ? 'Samsung Galaxy A54' : 'iPhone 13',
                'app_version' => '1.0.0', 'is_approved' => true, 'approved_at' => now(), 'last_seen_at' => now(),
            ]);
        }

        // A new phone waiting for approval.
        Device::firstOrCreate(['user_id' => $employees[4]->id, 'device_uid' => 'demo-new-phone'], [
            'platform' => 'android', 'model' => 'Xiaomi Redmi Note 13', 'app_version' => '1.0.0', 'is_approved' => false,
        ]);

        // Today: [employee index, check-in, late minutes, check-out or null]
        $days = [[0, '07:52', 0, null], [1, '07:58', 0, null], [2, '08:24', 24, null], [3, '08:05', 0, '13:10'], [5, '08:41', 41, null], [7, '07:45', 0, null]];
        foreach ($days as [$i, $in, $late, $out]) {
            $user = $employees[$i];
            $at = $today->setTimeFromTimeString($in);
            $attendance = Attendance::firstOrCreate(['user_id' => $user->id, 'work_date' => $today->toDateString()], [
                'work_location_id' => $office->id, 'shift_id' => $shift->id,
                'check_in_at' => $at, 'check_in_lat' => $office->latitude + 0.0002 * ($i - 3), 'check_in_lng' => $office->longitude + 0.00015 * ($i - 2),
                'check_in_accuracy' => 12, 'check_in_method' => 'gps', 'status' => $late ? 'late' : 'on_time', 'late_minutes' => $late,
                'check_out_at' => $out ? $today->setTimeFromTimeString($out) : null,
                'check_out_lat' => $out ? $office->latitude : null, 'check_out_lng' => $out ? $office->longitude : null,
                'check_out_method' => $out ? 'gps' : null,
                'worked_minutes' => $out ? (int) $at->diffInMinutes($today->setTimeFromTimeString($out)) : null,
                'early_leave_minutes' => $out ? 50 : 0,
                'last_ping_at' => now(),
            ]);

            if ($attendance->wasRecentlyCreated) {
                AttendanceEvent::record($attendance, AttendanceEvent::TYPE_IN, [
                    'method' => 'gps', 'occurred_at' => $at, 'latitude' => $attendance->check_in_lat, 'longitude' => $attendance->check_in_lng, 'accuracy' => 12,
                ]);
                foreach ([30, 90, 150] as $m) {
                    LocationPing::create([
                        'user_id' => $user->id, 'attendance_id' => $attendance->id, 'latitude' => $attendance->check_in_lat + 0.00005 * ($m / 30),
                        'longitude' => $attendance->check_in_lng, 'accuracy' => 15, 'distance_meters' => 20, 'is_inside' => true,
                        'source' => 'ping', 'recorded_at' => $at->addMinutes($m),
                    ]);
                }
            }
        }

        // Somebody left the area and sent a reason: waiting for review.
        $outside = Attendance::where('user_id', $employees[2]->id)->whereDate('work_date', $today)->first();
        if ($outside && ! AreaExit::where('attendance_id', $outside->id)->exists()) {
            AreaExit::create([
                'user_id' => $employees[2]->id, 'attendance_id' => $outside->id,
                'exited_at' => $today->setTime(10, 15), 'exit_lat' => $office->latitude + 0.004, 'exit_lng' => $office->longitude + 0.003,
                'reason' => 'ذهبت إلى مصرف الجمهورية لتسليم مستندات خاصة بالمصلحة.', 'reason_at' => $today->setTime(10, 20),
                'status' => AreaExit::STATUS_PENDING_REVIEW,
            ]);
        }

        // A missed selfie.
        $first = Attendance::where('user_id', $employees[0]->id)->whereDate('work_date', $today)->first();
        if ($first && ! SelfieRequest::where('attendance_id', $first->id)->exists()) {
            SelfieRequest::create(['user_id' => $employees[0]->id, 'attendance_id' => $first->id, 'requested_at' => $today->setTime(9, 30), 'due_at' => $today->setTime(9, 35), 'status' => 'missed']);
            SelfieRequest::create(['user_id' => $employees[0]->id, 'attendance_id' => $first->id, 'requested_at' => $today->setTime(10, 40), 'due_at' => $today->setTime(10, 45), 'taken_at' => $today->setTime(10, 42), 'inside_area' => true, 'liveness_passed' => true, 'status' => 'taken']);
        }

        // On approved leave today, and two requests waiting for a decision.
        EmployeeRequest::firstOrCreate(['user_id' => $employees[6]->id, 'type' => 'leave', 'starts_on' => $today->toDateString()], [
            'leave_type' => 'annual', 'ends_on' => $today->addDays(2)->toDateString(), 'reason' => 'إجازة عائلية', 'days' => 3,
            'status' => 'approved', 'reviewed_by' => $manager->id, 'reviewed_at' => now(),
        ]);
        EmployeeRequest::firstOrCreate(['user_id' => $employees[1]->id, 'type' => 'leave', 'starts_on' => $today->addDays(7)->toDateString()], [
            'leave_type' => 'annual', 'ends_on' => $today->addDays(9)->toDateString(), 'reason' => 'سفر لحضور مناسبة عائلية في مصراتة.', 'days' => 3, 'status' => 'pending',
        ]);
        EmployeeRequest::firstOrCreate(['user_id' => $employees[5]->id, 'type' => 'correction', 'starts_on' => $today->toDateString()], [
            'ends_on' => $today->toDateString(), 'start_time' => '08:00', 'reason' => 'وصلت في الوقت لكن التطبيق لم يعمل بسبب ضعف الشبكة.', 'status' => 'pending',
        ]);

        Holiday::firstOrCreate(['name' => 'عيد الاستقلال'], ['starts_on' => $today->setDate($today->year, 12, 24), 'ends_on' => $today->setDate($today->year, 12, 24)]);
    }
}
