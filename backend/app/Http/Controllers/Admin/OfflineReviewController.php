<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OfflineSubmission;
use App\Services\AttendanceException;
use App\Services\OfflineSyncService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Offline check-ins and check-outs the server could not apply on its own. */
class OfflineReviewController extends Controller
{
    public function index(): View
    {
        return view('admin.offline.index', [
            'submissions' => OfflineSubmission::with('user', 'reviewer')
                ->whereIn('status', [OfflineSubmission::STATUS_PENDING, OfflineSubmission::STATUS_REJECTED])
                ->orderByRaw('status = ? desc', [OfflineSubmission::STATUS_PENDING])
                ->latest()
                ->paginate(30),
        ]);
    }

    public function approve(Request $request, OfflineSubmission $submission, OfflineSyncService $sync): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
            'at' => ['required', 'date', 'before_or_equal:now'],
        ]);

        try {
            $sync->approve($submission, $request->user(), $data['reason'], CarbonImmutable::parse($data['at']));
        } catch (AttendanceException $e) {
            return back()->withInput()->withErrors(['at' => __($e->getMessage())]);
        }

        return back()->with('status', __('Applied.'));
    }

    public function reject(Request $request, OfflineSubmission $submission, OfflineSyncService $sync): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:1000']]);

        try {
            $sync->reject($submission, $request->user(), $data['reason']);
        } catch (AttendanceException $e) {
            return back()->withErrors(['reason' => __($e->getMessage())]);
        }

        return back()->with('status', __('Refused. The employee was notified.'));
    }
}
