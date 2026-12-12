<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Shift;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ShiftController extends Controller
{
    /** List + the add/edit form on the same page (?edit=ID). */
    public function index(Request $request): View
    {
        $editing = $request->filled('edit') ? Shift::find($request->integer('edit')) : null;

        return view('admin.shifts.index', [
            'shifts' => Shift::withCount('users')->orderBy('start_time')->get(),
            'shift' => $editing ?? new Shift(['start_time' => '08:00', 'end_time' => '16:00', 'grace_minutes' => 15, 'work_days' => [7, 1, 2, 3, 4]]),
        ]);
    }

    public function create(): RedirectResponse
    {
        return redirect()->route('admin.shifts.index');
    }

    public function store(Request $request): RedirectResponse
    {
        Shift::create($this->validated($request));

        return redirect()->route('admin.shifts.index')->with('status', __('Shift created.'));
    }

    public function edit(Shift $shift): RedirectResponse
    {
        return redirect()->route('admin.shifts.index', ['edit' => $shift->id]);
    }

    public function update(Request $request, Shift $shift): RedirectResponse
    {
        $shift->update($this->validated($request));

        return redirect()->route('admin.shifts.index')->with('status', __('Shift updated.'));
    }

    public function destroy(Shift $shift): RedirectResponse
    {
        $shift->delete();

        return redirect()->route('admin.shifts.index')->with('status', __('Shift deleted.'));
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
