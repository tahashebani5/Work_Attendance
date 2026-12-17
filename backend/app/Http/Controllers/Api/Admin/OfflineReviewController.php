<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\OfflineSubmission;
use App\Services\AttendanceException;
use App\Services\OfflineSyncService;
use App\Support\AdminPresenter as P;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * @tags Admin · Offline check-ins
 */
class OfflineReviewController extends Controller
{
    /** Offline check-ins waiting for review (first) and refused ones. */
    public function index(): JsonResponse
    {
        $page = OfflineSubmission::with('user', 'reviewer')
            ->whereIn('status', [OfflineSubmission::STATUS_PENDING, OfflineSubmission::STATUS_REJECTED])
            ->orderByRaw('status = ? desc', [OfflineSubmission::STATUS_PENDING])
            ->latest()
            ->paginate(30);

        return response()->json(P::page($page, fn (OfflineSubmission $o) => P::offline($o)));
    }

    public function approve(Request $request, OfflineSubmission $submission, OfflineSyncService $sync): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
            'at' => ['required', 'date', 'before_or_equal:now'],
        ]);

        try {
            $sync->approve($submission, $request->user(), $data['reason'], CarbonImmutable::parse($data['at'], config('app.timezone')));
        } catch (AttendanceException $e) {
            throw ValidationException::withMessages(['at' => __($e->getMessage())]);
        }

        return response()->json(['message' => __('Applied.')]);
    }

    public function reject(Request $request, OfflineSubmission $submission, OfflineSyncService $sync): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:1000']]);

        try {
            $sync->reject($submission, $request->user(), $data['reason']);
        } catch (AttendanceException $e) {
            throw ValidationException::withMessages(['reason' => __($e->getMessage())]);
        }

        return response()->json(['message' => __('Refused. The employee was notified.')]);
    }
}
