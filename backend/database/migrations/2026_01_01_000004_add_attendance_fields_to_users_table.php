<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->default('employee')->after('password'); // admin | employee
            $table->string('employee_code')->nullable()->unique()->after('role');
            $table->string('phone')->nullable()->after('employee_code');
            $table->string('department')->nullable()->after('phone');
            $table->string('job_title')->nullable()->after('department');
            $table->foreignId('work_location_id')->nullable()->after('job_title')->constrained()->nullOnDelete();
            $table->foreignId('shift_id')->nullable()->after('work_location_id')->constrained()->nullOnDelete();
            // null = use the default selfie policy
            $table->foreignId('selfie_policy_id')->nullable()->after('shift_id')->constrained()->nullOnDelete();
            $table->boolean('selfie_exempt')->default(false)->after('selfie_policy_id');
            $table->boolean('tracking_exempt')->default(false)->after('selfie_exempt');
            $table->string('face_photo_path')->nullable()->after('tracking_exempt');
            $table->boolean('is_active')->default(true)->after('face_photo_path');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('work_location_id');
            $table->dropConstrainedForeignId('shift_id');
            $table->dropConstrainedForeignId('selfie_policy_id');
            $table->dropColumn(['role', 'employee_code', 'phone', 'department', 'job_title', 'selfie_exempt', 'tracking_exempt', 'face_photo_path', 'is_active']);
        });
    }
};
