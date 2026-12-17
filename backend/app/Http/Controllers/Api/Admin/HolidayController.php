<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Holiday;
use App\Support\AdminPresenter as P;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @tags Admin · Holidays
 */
class HolidayController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $year = $request->integer('year') ?: (int) today()->year;

        return response()->json([
            'year' => $year,
            'data' => Holiday::where(fn ($q) => $q->whereYear('starts_on', $year)->orWhereYear('ends_on', $year))
                ->orderBy('starts_on')->get()->map(fn ($h) => P::holiday($h))->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
        ]);
        $data['ends_on'] ??= $data['starts_on'];

        $holiday = Holiday::create($data);

        return response()->json(['message' => __('Holiday added.'), 'data' => P::holiday($holiday)], 201);
    }

    public function destroy(Holiday $holiday): JsonResponse
    {
        $holiday->delete();

        return response()->json(['message' => __('Holiday deleted.')]);
    }
}
