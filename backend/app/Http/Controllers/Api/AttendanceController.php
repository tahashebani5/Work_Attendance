<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\AttendanceResource;
use App\Services\AttendanceService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AttendanceController extends ApiController
{
    public function __construct(private AttendanceService $attendance) {}

    public function checkIn(Request $request): JsonResponse
    {
        $request->validate($this->positionRules() + $this->proofRules() + [
            'selfie' => ['required', 'image', 'max:5120'],
        ]);

        $attendance = $this->attendance->checkIn($request->user(), $this->position($request), $request->file('selfie'), $this->proof($request));

        return response()->json([
            'message' => $attendance->status === 'late'
                ? "Checked in. You are {$attendance->late_minutes} minutes late."
                : 'Checked in. Have a good day!',
            'attendance' => new AttendanceResource($attendance),
        ], 201);
    }

    public function checkOut(Request $request): JsonResponse
    {
        $request->validate($this->positionRules() + $this->proofRules() + [
            'selfie' => ['nullable', 'image', 'max:5120'],
        ]);

        $attendance = $this->attendance->checkOut($request->user(), $this->position($request), $request->file('selfie'), $this->proof($request));

        return response()->json([
            'message' => 'Checked out. See you next time!',
            'attendance' => new AttendanceResource($attendance),
        ]);
    }

    public function history(Request $request): AnonymousResourceCollection
    {
        $month = $request->filled('month')
            ? CarbonImmutable::createFromFormat('Y-m', $request->input('month'))->startOfMonth()
            : CarbonImmutable::now()->startOfMonth();

        $items = $request->user()->attendances()
            ->with('workLocation')
            ->whereBetween('work_date', [$month->toDateString(), $month->endOfMonth()->toDateString()])
            ->orderByDesc('work_date')
            ->get();

        return AttendanceResource::collection($items)->additional([
            'summary' => [
                'month' => $month->format('Y-m'),
                'days_present' => $items->count(),
                'days_late' => $items->where('status', 'late')->count(),
                'late_minutes' => $items->sum('late_minutes'),
                'worked_minutes' => $items->sum('worked_minutes'),
                'outside_minutes' => $items->sum('outside_minutes'),
                'overtime_minutes' => $items->sum('overtime_minutes'),
            ],
        ]);
    }
}
