<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Proposal section 4: check-out flags early leave, and a forgotten check-out is marked
 * "check-out not recorded" and sent to admin review instead of being closed automatically.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->unsignedSmallInteger('early_leave_minutes')->default(0)->after('overtime_minutes');
            $table->boolean('check_out_missing')->default(false)->after('auto_checked_out');
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropColumn(['early_leave_minutes', 'check_out_missing']);
        });
    }
};
