<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\User;
use App\Support\AdminPresenter as P;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * @tags Admin · Departments
 */
class DepartmentController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => Department::with('manager')->withCount('users')->orderBy('name')->get()->map(fn ($d) => P::department($d))->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $department = Department::create($this->validated($request));

        return response()->json(['message' => __('Department created.'), 'data' => P::department($department->load('manager'))], 201);
    }

    public function update(Request $request, Department $department): JsonResponse
    {
        $department->update($this->validated($request, $department));

        return response()->json(['message' => __('Department updated.'), 'data' => P::department($department->load('manager'))]);
    }

    public function destroy(Department $department): JsonResponse
    {
        $department->delete();

        return response()->json(['message' => __('Department deleted.')]);
    }

    private function validated(Request $request, ?Department $department = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:191', Rule::unique('departments')->ignore($department)],
            'manager_id' => ['nullable', Rule::exists('users', 'id')->where('role', User::ROLE_EMPLOYEE)],
        ]);

        return $data + ['manager_id' => null];
    }
}
