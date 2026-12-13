<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\EmployeeRequestResource;
use App\Models\EmployeeRequest;
use App\Services\RequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RequestController extends ApiController
{
    public function __construct(private RequestService $requests) {}

    /** The employee's requests (newest first) and their annual leave balance. */
    public function index(Request $request): JsonResponse
    {
        $items = $request->user()->employeeRequests()->latest()->limit(100)->get();

        return response()->json([
            'data' => EmployeeRequestResource::collection($items),
            'balance' => $this->requests->annualBalance($request->user(), (int) now()->year) + ['year' => (int) now()->year],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(EmployeeRequest::TYPES)],
            'leave_type' => ['required_if:type,leave', 'nullable', Rule::in(EmployeeRequest::LEAVE_TYPES)],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'place' => ['nullable', 'string', 'max:191'],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
            'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:8192'],
        ]);

        if ($data['type'] === EmployeeRequest::TYPE_PERMISSION && ! empty($data['start_time']) && ! empty($data['end_time']) && $data['end_time'] <= $data['start_time']) {
            return response()->json(['message' => 'The return time must be after the leaving time.', 'errors' => ['end_time' => ['The return time must be after the leaving time.']]], 422);
        }

        $created = $this->requests->create($request->user(), $data, $request->file('attachment'));

        return response()->json(['message' => 'Request sent.', 'data' => new EmployeeRequestResource($created)], 201);
    }

    public function cancel(Request $request, EmployeeRequest $employeeRequest): JsonResponse
    {
        abort_unless($employeeRequest->user_id === $request->user()->id, 404);

        $this->requests->cancel($employeeRequest);

        return response()->json(['message' => 'Request cancelled.', 'data' => new EmployeeRequestResource($employeeRequest)]);
    }
}
