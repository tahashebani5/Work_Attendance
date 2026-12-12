<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\WorkLocation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WorkLocationController extends Controller
{
    public function index(): View
    {
        return view('admin.locations.index', ['locations' => WorkLocation::withCount('users')->orderBy('name')->get()]);
    }

    public function create(): View
    {
        return view('admin.locations.form', ['location' => new WorkLocation(['radius_meters' => 150, 'is_active' => true, 'latitude' => 32.8872, 'longitude' => 13.1913])]);
    }

    public function store(Request $request): RedirectResponse
    {
        WorkLocation::create($this->validated($request));

        return redirect()->route('admin.locations.index')->with('status', __('Work area created.'));
    }

    public function edit(WorkLocation $location): View
    {
        return view('admin.locations.form', compact('location'));
    }

    public function update(Request $request, WorkLocation $location): RedirectResponse
    {
        $location->update($this->validated($request));

        return redirect()->route('admin.locations.index')->with('status', __('Work area updated.'));
    }

    public function destroy(WorkLocation $location): RedirectResponse
    {
        $location->delete();

        return redirect()->route('admin.locations.index')->with('status', __('Work area deleted.'));
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'address' => ['nullable', 'string', 'max:191'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'radius_meters' => ['required', 'integer', 'min:30', 'max:5000'],
        ]) + ['is_active' => $request->boolean('is_active')];
    }
}
