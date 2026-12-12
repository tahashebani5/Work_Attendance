<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SelfiePolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SelfiePolicyController extends Controller
{
    /** List + the add/edit form on the same page (?edit=ID). */
    public function index(Request $request): View
    {
        $editing = $request->filled('edit') ? SelfiePolicy::find($request->integer('edit')) : null;

        return view('admin.policies.index', [
            'policies' => SelfiePolicy::withCount('users')->orderBy('interval_minutes')->get(),
            'policy' => $editing ?? new SelfiePolicy(['interval_minutes' => 60, 'response_minutes' => 5, 'randomize' => true, 'is_active' => true]),
            'employeesWithoutRule' => \App\Models\User::employees()->whereNull('selfie_policy_id')->where('selfie_exempt', false)->count(),
        ]);
    }

    public function create(): RedirectResponse
    {
        return redirect()->route('admin.policies.index');
    }

    public function store(Request $request): RedirectResponse
    {
        $this->saveDefault(SelfiePolicy::create($this->validated($request)));

        return redirect()->route('admin.policies.index')->with('status', __('Selfie rule created.'));
    }

    public function edit(SelfiePolicy $policy): RedirectResponse
    {
        return redirect()->route('admin.policies.index', ['edit' => $policy->id]);
    }

    public function update(Request $request, SelfiePolicy $policy): RedirectResponse
    {
        $policy->update($this->validated($request));
        $this->saveDefault($policy);

        return redirect()->route('admin.policies.index')->with('status', __('Selfie rule updated.'));
    }

    public function destroy(SelfiePolicy $policy): RedirectResponse
    {
        $policy->delete();

        return redirect()->route('admin.policies.index')->with('status', __('Selfie rule deleted.'));
    }

    /** Only one policy can be the default. */
    private function saveDefault(SelfiePolicy $policy): void
    {
        if ($policy->is_default) {
            SelfiePolicy::whereKeyNot($policy->id)->update(['is_default' => false]);
        }
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'interval_minutes' => ['required', 'integer', 'min:5', 'max:720'],
            'response_minutes' => ['required', 'integer', 'min:1', 'max:60'],
        ]) + [
            'randomize' => $request->boolean('randomize'),
            'is_default' => $request->boolean('is_default'),
            'is_active' => $request->boolean('is_active'),
        ];
    }
}
