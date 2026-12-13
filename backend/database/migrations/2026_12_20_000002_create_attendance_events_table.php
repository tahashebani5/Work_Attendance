<?php

use App\Support\AppendOnly;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every check-in and check-out is kept as its own event that can never be changed (proposal section 4).
 * The attendances row stays as the per-day summary that reports read.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->string('type', 10);                   // check_in | check_out
            $table->string('method', 20);                 // gps | qr | field_work | correction | on_behalf | auto | system
            $table->timestamp('occurred_at');             // the time the event counts for
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->float('accuracy')->nullable();
            $table->string('selfie')->nullable();
            // No foreign keys: removing a phone or a person must never touch (UPDATE) an event.
            $table->unsignedBigInteger('device_id')->nullable()->index();
            $table->unsignedBigInteger('actor_id')->nullable()->index(); // who acted for the employee
            $table->text('reason')->nullable();
            $table->foreignId('supersedes_id')->nullable()->constrained('attendance_events');
            $table->timestamp('created_at')->nullable();  // server time the event was written

            $table->index(['attendance_id', 'type']);
        });

        Schema::table('attendances', function (Blueprint $table) {
            $table->string('check_out_method', 20)->nullable()->after('check_out_selfie');
            $table->foreignId('check_in_by')->nullable()->after('check_in_method')->constrained('users')->nullOnDelete();
            $table->foreignId('check_out_by')->nullable()->after('check_out_method')->constrained('users')->nullOnDelete();
        });

        // Existing days get their events, so the timeline is complete for old records too.
        DB::table('attendances')->orderBy('id')->each(function (object $a) {
            $events = [[
                'attendance_id' => $a->id,
                'user_id' => $a->user_id,
                'type' => 'check_in',
                'method' => $a->check_in_method ?? 'gps',
                'occurred_at' => $a->check_in_at,
                'latitude' => $a->check_in_lat,
                'longitude' => $a->check_in_lng,
                'accuracy' => $a->check_in_accuracy,
                'selfie' => $a->check_in_selfie,
                'created_at' => $a->created_at ?? $a->check_in_at,
            ]];

            if ($a->check_out_at) {
                $method = $a->auto_checked_out ? 'system' : 'gps';
                $events[] = [
                    'attendance_id' => $a->id,
                    'user_id' => $a->user_id,
                    'type' => 'check_out',
                    'method' => $method,
                    'occurred_at' => $a->check_out_at,
                    'latitude' => $a->check_out_lat,
                    'longitude' => $a->check_out_lng,
                    'accuracy' => $a->check_out_accuracy,
                    'selfie' => $a->check_out_selfie,
                    'created_at' => $a->updated_at ?? $a->check_out_at,
                ];
                DB::table('attendances')->where('id', $a->id)->update(['check_out_method' => $method]);
            }

            DB::table('attendance_events')->insert($events);
        });

        AppendOnly::protect('attendance_events');
    }

    public function down(): void
    {
        AppendOnly::release('attendance_events');

        Schema::table('attendances', function (Blueprint $table) {
            $table->dropConstrainedForeignId('check_in_by');
            $table->dropConstrainedForeignId('check_out_by');
            $table->dropColumn('check_out_method');
        });

        Schema::dropIfExists('attendance_events');
    }
};
