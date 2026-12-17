<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditChain;
use App\Support\AdminPresenter as P;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @tags Admin · Permanent log
 */
class AuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $page = AuditLog::with('user')
            ->when($request->filled('user_id'), fn ($q) => $q->where('user_id', $request->integer('user_id')))
            ->when($request->filled('subject'), fn ($q) => $q->where('subject_type', $request->input('subject')))
            ->when($request->filled('date'), fn ($q) => $q->whereDate('created_at', $request->date('date')))
            ->orderByDesc('seq')
            ->paginate(50);

        return response()->json(P::page($page, fn (AuditLog $l) => P::audit($l)) + [
            'subjects' => AuditLog::query()->whereNotNull('subject_type')->distinct()->orderBy('subject_type')->pluck('subject_type'),
            'people' => User::whereIn('id', AuditLog::query()->whereNotNull('user_id')->distinct()->select('user_id'))->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** Check the hash chain now (it is also checked daily by audit:verify). */
    public function verify(AuditChain $chain): JsonResponse
    {
        $broken = $chain->verify();

        return response()->json([
            'intact' => $broken === null,
            'broken_at' => $broken,
            'count' => $chain->count(),
            'message' => $broken === null ? __('Log chain intact') : __('Log chain broken at entry #:seq', ['seq' => $broken]),
        ]);
    }
}
