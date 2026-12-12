<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('selfie_policies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            // How often a selfie is requested while checked in (e.g. 30, 60, 120).
            $table->unsignedSmallInteger('interval_minutes');
            // How long the employee has to send it.
            $table->unsignedSmallInteger('response_minutes')->default(5);
            // true = a random moment inside each interval, false = exactly every interval.
            $table->boolean('randomize')->default(true);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('selfie_policies');
    }
};
