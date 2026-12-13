<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Rotation / roster: for these dates, this employee works this shift (and optionally at this area).
        Schema::create('shift_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shift_id')->constrained()->cascadeOnDelete();
            $table->foreignId('work_location_id')->nullable()->constrained()->nullOnDelete();
            $table->date('starts_on');
            $table->date('ends_on')->nullable(); // null = until further notice
            $table->string('note')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'starts_on']);
        });

        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->timestamps();

            $table->index(['starts_on', 'ends_on']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedSmallInteger('annual_leave_days')->default(21)->after('is_active');
        });

        Schema::table('attendances', function (Blueprint $table) {
            $table->unsignedInteger('overtime_minutes')->default(0)->after('outside_minutes');
            $table->string('check_in_method', 20)->default('gps')->after('check_in_selfie'); // gps | qr | correction
            $table->float('check_in_face_score')->nullable()->after('check_in_method');
            $table->boolean('corrected')->default(false)->after('auto_checked_out');
        });

        // Leave, short permission, field work and attendance corrections, all reviewed by an admin or manager.
        Schema::create('employee_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);                 // leave | permission | field_work | correction
            $table->string('leave_type', 20)->nullable(); // annual | sick | emergency | unpaid
            $table->date('starts_on');
            $table->date('ends_on');
            $table->time('start_time')->nullable();     // permission / field work / correction check-in
            $table->time('end_time')->nullable();       // permission / field work / correction check-out
            $table->string('place')->nullable();        // field work: where
            $table->text('reason');
            $table->string('attachment_path')->nullable();
            $table->unsignedSmallInteger('days')->default(0); // working days of leave
            $table->string('status', 20)->default('pending'); // pending | approved | rejected | cancelled
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status', 'starts_on']);
        });

        Schema::table('location_pings', function (Blueprint $table) {
            $table->boolean('sent_late')->default(false)->after('source'); // saved on the phone while offline
        });

        Schema::table('work_locations', function (Blueprint $table) {
            $table->json('polygon')->nullable()->after('radius_meters'); // [[lat, lng], …]; null = circle
            $table->text('wifi_bssids')->nullable()->after('polygon');
            $table->boolean('require_wifi')->default(false)->after('wifi_bssids');
            $table->string('kiosk_token', 64)->nullable()->unique()->after('require_wifi');
        });

        Schema::table('devices', function (Blueprint $table) {
            $table->boolean('is_rooted')->default(false)->after('app_version');
            $table->boolean('is_emulator')->default(false)->after('is_rooted');
        });
    }

    public function down(): void
    {
        Schema::table('devices', fn (Blueprint $t) => $t->dropColumn(['is_rooted', 'is_emulator']));
        Schema::table('work_locations', function (Blueprint $t) {
            $t->dropUnique(['kiosk_token']);
            $t->dropColumn(['polygon', 'wifi_bssids', 'require_wifi', 'kiosk_token']);
        });
        Schema::table('location_pings', fn (Blueprint $t) => $t->dropColumn('sent_late'));
        Schema::dropIfExists('employee_requests');
        Schema::table('attendances', fn (Blueprint $t) => $t->dropColumn(['overtime_minutes', 'check_in_method', 'check_in_face_score', 'corrected']));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('annual_leave_days'));
        Schema::dropIfExists('holidays');
        Schema::dropIfExists('shift_assignments');
    }
};
