<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Shift;
use App\Support\AdminPresenter as P;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @tags Admin · Shifts
 */
class ShiftController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => Shift::withCount('users')->orderBy('start_time')->get()->map(fn ($s) => P::shift($s))->values()]);
    }

    public function show(Shift $shift): JsonResponse
    {
        return response()->json(['data' => P::shift($shift->loadCount('users'))]);
    }

    public function store(Request $request): JsonResponse
    {
        $shift = Shift::create($this->validated($request));

        return response()->json(['message' => __('Shift created.'), 'data' => P::shift($shift)], 201);
    }

    public function update(Request $request, Shift $shift): JsonResponse
    {
        $shift->update($this->validated($request));

        return response()->json(['message' => __('Shift updated.'), 'data' => P::shift($shift)]);
    }

    public function destroy(Shift $shift): JsonResponse
    {
        $shift->delete();

        return response()->json(['message' => __('Shift deleted.')]);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            'grace_minutes' => ['required', 'integer', 'min:0', 'max:180'],
            'work_days' => ['required', 'array', 'min:1'],
            'work_days.*' => ['integer', 'between:1,7'],
        ]);

        $data['work_days'] = array_values(array_map('intval', $data['work_days']));

        return $data;
    }
}
