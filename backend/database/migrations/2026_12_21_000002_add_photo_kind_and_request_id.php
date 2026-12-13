<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which photo was taken (selfie or office), whether the action was recorded offline, and the app's
 * request id so a resent request returns the saved result instead of recording twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_events', function (Blueprint $table) {
            $table->string('photo_kind', 10)->nullable()->after('selfie');
            $table->string('client_request_id', 64)->nullable()->after('reason');
            $table->boolean('offline')->default(false)->after('client_request_id');
            $table->unique(['user_id', 'client_request_id']);
        });

        Schema::table('attendances', function (Blueprint $table) {
            $table->string('check_in_photo_kind', 10)->nullable()->after('check_in_selfie');
            $table->boolean('check_in_offline')->default(false)->after('check_in_method');
            $table->string('check_out_photo_kind', 10)->nullable()->after('check_out_selfie');
            $table->boolean('check_out_offline')->default(false)->after('check_out_method');
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropColumn(['check_in_photo_kind', 'check_in_offline', 'check_out_photo_kind', 'check_out_offline']);
        });

        Schema::table('attendance_events', function (Blueprint $table) {
            // MySQL may be using the unique index for the user_id foreign key: give the key its own index first.
            $table->index('user_id');
            $table->dropUnique(['user_id', 'client_request_id']);
            $table->dropColumn(['photo_kind', 'client_request_id', 'offline']);
        });
    }
};
