<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every check-in or check-out made without internet and sent later, with how its time was worked out
 * and what happened to it: applied, waiting for an admin, or refused.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offline_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('device_id')->nullable()->index();
            $table->string('client_request_id', 64);
            $table->string('type', 10); // check_in | check_out
            $table->string('method', 20)->default('gps');
            $table->json('position');   // latitude, longitude, accuracy, is_mocked
            $table->string('photo')->nullable();
            $table->string('photo_kind', 10)->nullable();
            $table->json('clock');      // the raw values the phone sent
            $table->timestamp('resolved_at')->nullable();
            $table->string('time_source', 10)->nullable(); // same_boot | anchor
            $table->integer('phone_clock_offset_seconds')->nullable();
            $table->integer('gps_offset_seconds')->nullable();
            $table->timestamp('gps_at')->nullable();
            $table->json('flags');      // blocking: review needed
            $table->json('notes');      // informational
            $table->string('status', 20); // applied | pending_review | rejected
            $table->string('reject_code', 40)->nullable();
            $table->foreignId('attendance_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'client_request_id']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offline_submissions');
    }
};
