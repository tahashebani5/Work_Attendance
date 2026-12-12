<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('work_location_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained()->nullOnDelete();
            $table->date('work_date');

            $table->timestamp('check_in_at');
            $table->decimal('check_in_lat', 10, 7);
            $table->decimal('check_in_lng', 10, 7);
            $table->float('check_in_accuracy')->nullable();
            $table->string('check_in_selfie')->nullable();

            $table->timestamp('check_out_at')->nullable();
            $table->decimal('check_out_lat', 10, 7)->nullable();
            $table->decimal('check_out_lng', 10, 7)->nullable();
            $table->float('check_out_accuracy')->nullable();
            $table->string('check_out_selfie')->nullable();
            $table->boolean('auto_checked_out')->default(false);

            $table->string('status')->default('on_time'); // on_time | late
            $table->unsignedSmallInteger('late_minutes')->default(0);
            $table->unsignedInteger('worked_minutes')->nullable();
            $table->unsignedInteger('outside_minutes')->default(0);

            $table->timestamp('next_selfie_at')->nullable();
            $table->timestamp('last_ping_at')->nullable();
            $table->timestamp('signal_lost_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'work_date']);
            $table->index(['check_out_at', 'next_selfie_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendances');
    }
};
