<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\SelfiePolicy;
use App\Models\User;
use App\Support\AdminPresenter as P;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @tags Admin · Selfie rules
 */
class SelfiePolicyController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => SelfiePolicy::withCount('users')->orderBy('interval_minutes')->get()->map(fn ($p) => P::policy($p))->values(),
            'employees_without_rule' => User::employees()->whereNull('selfie_policy_id')->where('selfie_exempt', false)->count(),
        ]);
    }

    public function show(SelfiePolicy $policy): JsonResponse
    {
        return response()->json(['data' => P::policy($policy->loadCount('users'))]);
    }

    public function store(Request $request): JsonResponse
    {
        $policy = SelfiePolicy::create($this->validated($request));
        $this->saveDefault($policy);

        return response()->json(['message' => __('Selfie rule created.'), 'data' => P::policy($policy)], 201);
    }

    public function update(Request $request, SelfiePolicy $policy): JsonResponse
    {
        $policy->update($this->validated($request));
        $this->saveDefault($policy);

        return response()->json(['message' => __('Selfie rule updated.'), 'data' => P::policy($policy)]);
    }

    public function destroy(SelfiePolicy $policy): JsonResponse
    {
        $policy->delete();

        return response()->json(['message' => __('Selfie rule deleted.')]);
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
            'randomize' => ['nullable', 'boolean'],
            'is_default' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]) + [
            'randomize' => $request->boolean('randomize'),
            'is_default' => $request->boolean('is_default'),
            'is_active' => $request->boolean('is_active'),
        ];
    }
}
