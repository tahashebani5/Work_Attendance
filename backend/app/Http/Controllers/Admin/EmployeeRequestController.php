<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmployeeRequest;
use App\Models\User;
use App\Services\RequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EmployeeRequestController extends Controller
{
    public function __construct(private RequestService $requests) {}

    public function index(Request $request): View
    {
        $viewer = $request->user();
        $status = $request->input('status', 'pending');

        $base = EmployeeRequest::query()->visibleTo($viewer)
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->input('type')))
            ->when($request->filled('user_id'), fn ($q) => $q->where('user_id', $request->integer('user_id')));

        $counts = (clone $base)->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        $items = (clone $base)->with('user.department', 'reviewer')
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")
            ->latest()
            ->paginate(30)
            ->withQueryString();

        $balances = $items->getCollection()->where('type', EmployeeRequest::TYPE_LEAVE)->where('leave_type', 'annual')
            ->mapWithKeys(fn (EmployeeRequest $r) => [$r->id => $this->requests->annualBalance($r->user, $r->starts_on->year)]);

        return view('admin.requests.index', [
            'items' => $items,
            'status' => $status,
            'counts' => $counts,
            'balances' => $balances,
            'employees' => User::employees()->visibleTo($viewer)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function review(Request $request, EmployeeRequest $employeeRequest): RedirectResponse
    {
        abort_unless(EmployeeRequest::visibleTo($request->user())->whereKey($employeeRequest->id)->exists(), 404);
        abort_if($employeeRequest->user_id === $request->user()->id, 403, __('You cannot review your own request.'));

        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'review_note' => ['nullable', 'string', 'max:191'],
        ]);

        $this->requests->review($employeeRequest, $request->user(), $data['decision'], $data['review_note'] ?? null);

        return back()->with('status', $data['decision'] === 'approved' ? __('Request approved.') : __('Request rejected.'));
    }

    public function attachment(Request $request, EmployeeRequest $employeeRequest)
    {
        abort_unless(EmployeeRequest::visibleTo($request->user())->whereKey($employeeRequest->id)->exists(), 404);

        return $this->requests->attachmentResponse($employeeRequest);
    }
}
