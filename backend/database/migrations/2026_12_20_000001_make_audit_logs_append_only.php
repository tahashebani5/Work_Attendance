<?php

use App\Models\AuditLog;
use App\Support\AppendOnly;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The audit log becomes the permanent record (proposal 5.6): numbered entries, each linked to the
 * previous one by a SHA-256 hash, with UPDATE and DELETE refused by the database.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            // MySQL's json type rewrites the text it stores, which would break the hashes.
            $table->longText('changes')->nullable()->change();
            $table->unsignedBigInteger('seq')->nullable()->unique()->after('id');
            $table->char('prev_hash', 64)->nullable();
            $table->char('hash', 64)->nullable();
            $table->text('reason')->nullable()->after('changes');
            $table->string('actor_name')->nullable()->after('user_id');
            // A "set null on delete" link would be an UPDATE, which the triggers refuse.
            $table->dropForeign(['user_id']);
        });

        $names = DB::table('users')->pluck('name', 'id');
        $prev = AuditLog::GENESIS;
        $seq = 0;

        DB::table('audit_logs')->orderBy('id')->each(function (object $row) use ($names, &$prev, &$seq) {
            $raw = (array) $row;
            $raw['seq'] = ++$seq;
            $raw['actor_name'] = $row->user_id ? ($names[$row->user_id] ?? null) : null;
            $hash = AuditLog::hashFor($raw, $prev);

            DB::table('audit_logs')->where('id', $row->id)->update([
                'seq' => $raw['seq'],
                'actor_name' => $raw['actor_name'],
                'prev_hash' => $prev,
                'hash' => $hash,
            ]);

            $prev = $hash;
        });

        AppendOnly::protect('audit_logs');
    }

    public function down(): void
    {
        AppendOnly::release('audit_logs');

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropUnique(['seq']);
            $table->dropColumn(['seq', 'prev_hash', 'hash', 'reason', 'actor_name']);
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
    }
};
