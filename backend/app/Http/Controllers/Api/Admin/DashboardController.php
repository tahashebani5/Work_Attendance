<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AreaExit;
use App\Models\Department;
use App\Models\Device;
use App\Models\EmployeeRequest;
use App\Models\OfflineSubmission;
use App\Models\SelfiePolicy;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkLocation;
use App\Services\AdminOverview;
use App\Support\AdminPresenter as P;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @tags Admin · Dashboard
 */
class DashboardController extends Controller
{
    /** Today: KPIs, every employee's state, live map, arrivals and latest events. */
    public function overview(Request $request, AdminOverview $overview): JsonResponse
    {
        return response()->json($overview->build($request->user(), $request->integer('area') ?: null));
    }

    /** Small counters for the sidebar badges (things waiting for the admin). */
    public function badges(Request $request): JsonResponse
    {
        $viewer = $request->user();

        return response()->json([
            'requests' => EmployeeRequest::visibleTo($viewer)->where('status', EmployeeRequest::STATUS_PENDING)->count(),
            'exits' => AreaExit::visibleTo($viewer)->where('status', AreaExit::STATUS_PENDING_REVIEW)->count(),
            'devices' => $viewer->isAdmin() ? Device::where('is_approved', false)->count() : 0,
            'offline' => $viewer->isAdmin() ? OfflineSubmission::pending()->count() : 0,
        ]);
    }

    /** Short lists for the dashboard's drop-downs (filters and forms). */
    public function lookups(Request $request): JsonResponse
    {
        $viewer = $request->user();

        return response()->json([
            'employees' => User::employees()->visibleTo($viewer)->orderBy('name')->get(['id', 'name', 'employee_code', 'is_active']),
            'departments' => ($viewer->isAdmin() ? Department::query() : $viewer->managedDepartments())->orderBy('name')->get(['id', 'name']),
            'locations' => WorkLocation::orderBy('name')->get(['id', 'name', 'is_active']),
            'shifts' => Shift::orderBy('start_time')->get()->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'label' => $s->label()]),
            'policies' => SelfiePolicy::orderBy('interval_minutes')->get(['id', 'name', 'is_default', 'is_active']),
            'managers' => $viewer->isAdmin() ? User::employees()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'employee_code']) : [],
            'server_time' => P::time(now()),
            'timezone' => config('app.timezone'),
        ]);
    }
}
