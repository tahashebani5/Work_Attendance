<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Holiday;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HolidayController extends Controller
{
    public function index(Request $request): View
    {
        $year = $request->integer('year') ?: (int) today()->year;

        return view('admin.holidays.index', [
            'holidays' => Holiday::whereYear('starts_on', $year)->orWhereYear('ends_on', $year)->orderBy('starts_on')->get(),
            'year' => $year,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
        ]);
        $data['ends_on'] ??= $data['starts_on'];

        Holiday::create($data);

        return redirect()->route('admin.holidays.index', ['year' => substr($data['starts_on'], 0, 4)])->with('status', __('Holiday added.'));
    }

    public function destroy(Holiday $holiday): RedirectResponse
    {
        $holiday->delete();

        return back()->with('status', __('Holiday deleted.'));
    }
}
