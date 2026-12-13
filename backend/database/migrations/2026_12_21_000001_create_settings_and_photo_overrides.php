<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * System-wide attendance settings (mode, photo rule, photo kind, offline) and per-employee photo overrides.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->text('value')->nullable();
            $table->timestamp('updated_at')->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            // null = follow the system setting.
            $table->string('check_in_photo', 10)->nullable()->after('selfie_exempt');
            $table->string('check_in_photo_kind', 10)->nullable()->after('check_in_photo');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['check_in_photo', 'check_in_photo_kind']);
        });

        Schema::dropIfExists('settings');
    }
};
