<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Support\Facades\DB;

/** Checks the audit log's hash chain from the first entry to the last. */
class AuditChain
{
    /** The first broken seq, or null when every entry is intact. */
    public function verify(): ?int
    {
        $expectedSeq = 1;
        $prevHash = AuditLog::GENESIS;
        $broken = null;

        DB::table('audit_logs')->orderBy('seq')->chunk(1000, function ($rows) use (&$expectedSeq, &$prevHash, &$broken) {
            foreach ($rows as $row) {
                $raw = (array) $row;

                if ((int) $row->seq !== $expectedSeq) {
                    $broken = $expectedSeq; // an entry is missing

                    return false;
                }

                if ($row->prev_hash !== $prevHash || $row->hash !== AuditLog::hashFor($raw, $prevHash)) {
                    $broken = (int) $row->seq;

                    return false;
                }

                $prevHash = $row->hash;
                $expectedSeq++;
            }
        });

        return $broken;
    }

    public function count(): int
    {
        return DB::table('audit_logs')->count();
    }
}
