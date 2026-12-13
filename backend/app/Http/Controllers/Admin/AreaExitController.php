<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AreaExit;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\PushNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AreaExitController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->input('status', 'pending_review');

        $base = AreaExit::query()->visibleTo($request->user())
            ->when($request->filled('date'), fn ($q) => $q->whereDate('exited_at', $request->date('date')))
            ->when($request->filled('user_id'), fn ($q) => $q->where('user_id', $request->integer('user_id')));

        $counts = (clone $base)->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        $exits = (clone $base)->with('user.workLocation', 'reviewer')
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->latest('exited_at')
            ->paginate(30)
            ->withQueryString();

        return view('admin.exits.index', [
            'exits' => $exits,
            'status' => $status,
            'counts' => $counts,
            'employees' => User::employees()->visibleTo($request->user())->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function review(Request $request, AreaExit $exit, PushNotifier $push): RedirectResponse
    {
        abort_unless(AreaExit::visibleTo($request->user())->whereKey($exit->id)->exists(), 404);

        $data = $request->validate([
            'decision' => ['required', 'in:accepted,rejected'],
            'review_note' => ['nullable', 'string', 'max:191'],
        ]);

        $exit->update([
            'status' => $data['decision'],
            'review_note' => $data['review_note'] ?? null,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        AuditLog::record($data['decision'], $exit, ['review_note' => $data['review_note'] ?? null], $exit->user->name.' · '.$exit->exited_at->format('Y-m-d H:i'));

        $push->toUser($exit->user, $data['decision'] === 'accepted' ? 'Your exit reason was accepted' : 'Your exit reason was rejected',
            $data['review_note'] ?: 'Exit at '.$exit->exited_at->format('H:i').' has been reviewed.',
            [
                'type' => 'exit_reviewed',
                'area_exit_id' => $exit->id,
                'decision' => $data['decision'],
                'note' => $data['review_note'] ?? null,
                'exit_time' => $exit->exited_at->format('H:i'),
            ]);

        return back()->with('status', $data['decision'] === 'accepted' ? __('Exit accepted.') : __('Exit rejected.'));
    }
}
