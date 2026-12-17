<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditChain;
use App\Support\AppendOnly;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\Concerns\AdminApi;
use Tests\TestCase;

class AuditLogIntegrityTest extends TestCase
{
    use AdminApi, RefreshDatabase;

    public function test_entries_get_consecutive_seq_and_a_valid_chain(): void
    {
        $first = AuditLog::record('created', null, ['الاسم' => ['قديم', 'جديد'], 'nested' => ['a' => [1, 2]]], 'Employee');
        $second = AuditLog::record('updated', null, ['field' => [1, 2]], 'Shift', 'سبب التعديل');
        $third = AuditLog::record('deleted', null, [], 'Holiday');

        $logs = AuditLog::orderBy('seq')->get();
        $this->assertSame([1, 2, 3], $logs->pluck('seq')->all());
        $this->assertSame(AuditLog::GENESIS, $logs[0]->prev_hash);
        $this->assertSame($logs[0]->hash, $logs[1]->prev_hash);
        $this->assertSame($logs[1]->hash, $logs[2]->prev_hash);
        $this->assertSame('سبب التعديل', $second->fresh()->reason);
        $this->assertNull(app(AuditChain::class)->verify());
    }

    public function test_two_writes_in_one_transaction_chain_correctly(): void
    {
        DB::transaction(function () {
            AuditLog::record('corrected', null, ['check_in_at' => ['08:40', '08:00']], 'A');
            AuditLog::record('approved', null, ['review_note' => null], 'B');
        });

        $this->assertSame([1, 2], AuditLog::orderBy('seq')->pluck('seq')->all());
        $this->assertNull(app(AuditChain::class)->verify());
    }

    public function test_database_refuses_update(): void
    {
        AuditLog::record('created', null, [], 'X');

        $this->expectException(QueryException::class);
        DB::table('audit_logs')->update(['action' => 'x']);
    }

    public function test_database_refuses_delete(): void
    {
        AuditLog::record('created', null, [], 'X');

        $this->expectException(QueryException::class);
        DB::table('audit_logs')->delete();
    }

    public function test_model_refuses_update(): void
    {
        $log = AuditLog::record('created', null, [], 'X');

        $this->expectException(LogicException::class);
        $log->update(['action' => 'x']);
    }

    public function test_model_refuses_delete(): void
    {
        $log = AuditLog::record('created', null, [], 'X');

        $this->expectException(LogicException::class);
        $log->delete();
    }

    public function test_verify_detects_tampering(): void
    {
        AuditLog::record('created', null, [], 'One');
        AuditLog::record('created', null, [], 'Two');
        AuditLog::record('created', null, [], 'Three');

        AppendOnly::release('audit_logs');
        DB::table('audit_logs')->where('seq', 2)->update(['subject_label' => 'Changed']);

        $this->assertSame(2, app(AuditChain::class)->verify());
        $this->artisan('audit:verify')->expectsOutputToContain('seq 2')->assertFailed();
    }

    public function test_audit_page_shows_reason_and_can_verify(): void
    {
        $admin = User::factory()->admin()->create();
        AuditLog::record('setting_changed', null, ['mode' => ['photo', 'auto']], 'attendance_mode', 'تجربة الوضع التلقائي');

        $this->adminApi('GET', 'audit', [], $admin)
            ->assertOk()
            ->assertJsonPath('data.0.reason', 'تجربة الوضع التلقائي')
            ->assertJsonPath('data.0.seq', 1);

        $this->adminApi('POST', 'audit/verify', [], $admin)
            ->assertOk()
            ->assertJsonPath('intact', true)
            ->assertJsonPath('broken_at', null);
    }
}
