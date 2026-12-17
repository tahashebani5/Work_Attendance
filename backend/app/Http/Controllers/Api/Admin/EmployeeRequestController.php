<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmployeeRequest;
use App\Services\RequestService;
use App\Support\AdminPresenter as P;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @tags Admin · Employee requests
 */
class EmployeeRequestController extends Controller
{
    public function __construct(private RequestService $requests) {}

    /** Leave, permission, field work and correction requests; pending ones first. */
    public function index(Request $request): JsonResponse
    {
        $status = $request->input('status', 'pending');

        $base = EmployeeRequest::query()->visibleTo($request->user())
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->input('type')))
            ->when($request->filled('user_id'), fn ($q) => $q->where('user_id', $request->integer('user_id')));

        $counts = (clone $base)->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        $page = (clone $base)->with('user.department', 'reviewer')
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")
            ->latest()
            ->paginate(30);

        return response()->json(P::page($page, fn (EmployeeRequest $r) => P::employeeRequest($r,
            $r->type === EmployeeRequest::TYPE_LEAVE && $r->leave_type === 'annual' ? $this->requests->annualBalance($r->user, $r->starts_on->year) : null,
        )) + [
            'status' => $status,
            'counts' => $counts,
        ]);
    }

    /** Approve or reject. Nobody can review their own request. */
    public function review(Request $request, EmployeeRequest $employeeRequest): JsonResponse
    {
        abort_unless(EmployeeRequest::visibleTo($request->user())->whereKey($employeeRequest->id)->exists(), 404);
        abort_if($employeeRequest->user_id === $request->user()->id, 403, __('You cannot review your own request.'));

        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'review_note' => ['nullable', 'string', 'max:191'],
        ]);

        $this->requests->review($employeeRequest, $request->user(), $data['decision'], $data['review_note'] ?? null);

        return response()->json(['message' => $data['decision'] === 'approved' ? __('Request approved.') : __('Request rejected.')]);
    }

    /** The file the employee attached (medical report…). */
    public function attachment(Request $request, EmployeeRequest $employeeRequest)
    {
        abort_unless(EmployeeRequest::visibleTo($request->user())->whereKey($employeeRequest->id)->exists(), 404);

        return $this->requests->attachmentResponse($employeeRequest);
    }
}
