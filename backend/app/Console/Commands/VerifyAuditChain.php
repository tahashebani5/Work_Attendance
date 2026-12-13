<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AuditChain;
use App\Services\PushNotifier;
use Illuminate\Console\Command;

class VerifyAuditChain extends Command
{
    protected $signature = 'audit:verify';

    protected $description = 'Check that no entry of the permanent log was changed or removed';

    public function handle(AuditChain $chain, PushNotifier $push): int
    {
        $broken = $chain->verify();

        if ($broken === null) {
            $this->info('Log chain intact ('.$chain->count().' entries)');

            return self::SUCCESS;
        }

        $this->error("Log chain broken at seq {$broken}");

        User::where('role', User::ROLE_ADMIN)->where('is_active', true)->get()
            ->each(fn (User $admin) => $push->toUser($admin, 'Audit log tampering detected',
                "The permanent log does not match its hashes from entry #{$broken} on.",
                ['type' => 'audit_broken', 'seq' => $broken]));

        return self::FAILURE;
    }
}
