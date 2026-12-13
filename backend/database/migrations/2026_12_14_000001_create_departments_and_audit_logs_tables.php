<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            // The manager sees this department in the admin panel, reviews its requests and gets its alerts.
            $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('department_id')->nullable()->after('phone')->constrained()->nullOnDelete();
        });

        // Turn the old free-text department names into real departments.
        $names = DB::table('users')->whereNotNull('department')->where('department', '!=', '')->distinct()->pluck('department');
        foreach ($names as $name) {
            $id = DB::table('departments')->where('name', trim($name))->value('id')
                ?? DB::table('departments')->insertGetId(['name' => trim($name), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('users')->where('department', $name)->update(['department_id' => $id]);
        }

        // The text column is replaced by the department_id link.
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('department'));

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // who did it
            $table->string('action', 60);                                            // created | updated | deleted | approved …
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('subject_label')->nullable();
            $table->json('changes')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['subject_type', 'subject_id']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::table('users', function (Blueprint $table) {
            $table->string('department')->nullable()->after('phone');
            $table->dropConstrainedForeignId('department_id');
        });
        Schema::dropIfExists('departments');
    }
};
