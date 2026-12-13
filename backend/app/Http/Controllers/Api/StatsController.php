<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\PayslipController;
use App\Services\MonthlySummary;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StatsController extends ApiController
{
    /** The month's totals and day-by-day statuses for the stats screen, plus a link to the PDF statement. */
    public function month(Request $request, MonthlySummary $summary): JsonResponse
    {
        $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $month = $request->filled('month')
            ? CarbonImmutable::createFromFormat('Y-m-d', $request->input('month').'-01')->startOfMonth()
            : CarbonImmutable::now()->startOfMonth();

        if ($month->isAfter(now())) {
            return response()->json(['message' => 'That month has not started yet.'], 422);
        }

        $user = $request->user();
        $current = $summary->forUser($user, $month);
        $previous = $summary->forUser($user, $month->subMonth())['totals'];

        return response()->json($current + [
            'previous' => [
                'attendance_rate' => $previous['attendance_rate'],
                'on_time_rate' => $previous['on_time_rate'],
                'worked_minutes' => $previous['worked_minutes'],
            ],
            'pdf_url' => PayslipController::link($user, $month->format('Y-m'), $request->input('lang') === 'ar' ? 'ar' : 'en'),
        ]);
    }
}
