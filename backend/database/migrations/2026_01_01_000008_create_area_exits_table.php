<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('area_exits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('attendance_id')->constrained()->cascadeOnDelete();
            $table->timestamp('exited_at');
            $table->decimal('exit_lat', 10, 7)->nullable();
            $table->decimal('exit_lng', 10, 7)->nullable();
            $table->timestamp('returned_at')->nullable();
            $table->unsignedInteger('duration_minutes')->nullable();
            $table->text('reason')->nullable();
            $table->timestamp('reason_at')->nullable();
            $table->string('status')->default('open'); // open | pending_review | accepted | rejected
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamp('escalated_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'returned_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('area_exits');
    }
};
