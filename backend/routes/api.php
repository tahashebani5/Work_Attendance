<?php

use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\OfflineSyncController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\LocationController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\RequestController;
use App\Http\Controllers\Api\SelfieController;
use App\Http\Controllers\Api\StatsController;
use App\Http\Controllers\Api\TeamController;
use App\Http\Controllers\Api\Admin;
use App\Http\Middleware\SetApiLocale;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

    Route::middleware(['auth:sanctum', 'device'])->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::put('me/fcm-token', [AuthController::class, 'updateFcmToken']);
        Route::get('me', [ProfileController::class, 'me']);
        Route::put('me/password', [AuthController::class, 'changePassword'])->middleware('throttle:5,1');
        Route::get('stats', [StatsController::class, 'month']);
        Route::get('team', [TeamController::class, 'today']);

        Route::post('attendance/check-in', [AttendanceController::class, 'checkIn']);
        Route::post('attendance/check-out', [AttendanceController::class, 'checkOut']);
        Route::post('attendance/offline', [OfflineSyncController::class, 'store'])->middleware('throttle:30,1');
        Route::get('attendance/history', [AttendanceController::class, 'history']);

        Route::post('location/ping', [LocationController::class, 'ping'])->middleware('throttle:30,1');
        Route::get('exits', [LocationController::class, 'exits']);
        Route::post('exits/{exit}/reason', [LocationController::class, 'submitReason']);

        Route::get('selfies/pending', [SelfieController::class, 'pending']);
        Route::post('selfies/{selfieRequest}', [SelfieController::class, 'submit']);

        Route::get('notifications', [NotificationController::class, 'index']);
        Route::post('notifications/read-all', [NotificationController::class, 'readAll']);

        Route::get('requests', [RequestController::class, 'index']);
        Route::post('requests', [RequestController::class, 'store'])->middleware('throttle:20,1');
        Route::post('requests/{employeeRequest}/cancel', [RequestController::class, 'cancel']);
    });
});

/*
|--------------------------------------------------------------------------
| Admin API (/api/v1/admin) — used by the admin dashboard web app (../dashboard)
|--------------------------------------------------------------------------
| Sign in with POST /api/v1/admin/auth/login (email + password) → Bearer token.
| Admins see everything; department managers see only their departments
| and can't open the settings endpoints (areas, shifts, rules, departments…).
*/
Route::prefix('v1/admin')->middleware(SetApiLocale::class)->group(function () {
    Route::post('auth/login', [Admin\AuthController::class, 'login'])->middleware('throttle:10,1');

    Route::middleware(['auth:sanctum', 'admin.token'])->group(function () {
        Route::get('auth/me', [Admin\AuthController::class, 'me']);
        Route::post('auth/logout', [Admin\AuthController::class, 'logout']);
        Route::put('auth/password', [Admin\AuthController::class, 'changePassword'])->middleware('throttle:5,1');

        Route::get('overview', [Admin\DashboardController::class, 'overview']);
        Route::get('lookups', [Admin\DashboardController::class, 'lookups']);
        Route::get('badges', [Admin\DashboardController::class, 'badges']);

        Route::get('employees', [Admin\EmployeeController::class, 'index']);
        Route::get('employees/{employee}', [Admin\EmployeeController::class, 'show'])->whereNumber('employee');

        Route::get('exits', [Admin\AreaExitController::class, 'index']);
        Route::post('exits/{exit}/review', [Admin\AreaExitController::class, 'review']);

        Route::get('requests', [Admin\EmployeeRequestController::class, 'index']);
        Route::post('requests/{employeeRequest}/review', [Admin\EmployeeRequestController::class, 'review']);
        Route::get('requests/{employeeRequest}/attachment', [Admin\EmployeeRequestController::class, 'attachment']);

        Route::get('selfies', [Admin\SelfieController::class, 'index']);
        Route::get('photo', [Admin\SelfieController::class, 'photo']);

        Route::get('reports/attendance', [Admin\ReportController::class, 'attendance']);
        Route::get('reports/attendance/{attendance}', [Admin\ReportController::class, 'show']);
        Route::get('reports/monthly', [Admin\ReportController::class, 'monthly']);

        // Admins only (not department managers).
        Route::middleware('admin.full')->group(function () {
            Route::post('employees', [Admin\EmployeeController::class, 'store']);
            Route::post('employees/photo-rule', [Admin\EmployeeController::class, 'photoRule']);
            // POST (multipart, with a face photo) or PUT (JSON).
            Route::match(['put', 'post'], 'employees/{employee}', [Admin\EmployeeController::class, 'update'])->whereNumber('employee');
            Route::post('employees/{employee}/on-behalf', [Admin\EmployeeController::class, 'onBehalf']);
            Route::post('employees/{employee}/assignments', [Admin\EmployeeController::class, 'addAssignment']);
            Route::delete('assignments/{assignment}', [Admin\EmployeeController::class, 'removeAssignment']);
            Route::post('devices/{device}/approve', [Admin\EmployeeController::class, 'approveDevice']);
            Route::delete('devices/{device}', [Admin\EmployeeController::class, 'removeDevice']);

            Route::apiResource('locations', Admin\WorkLocationController::class);
            Route::post('locations/{location}/kiosk', [Admin\WorkLocationController::class, 'newKioskLink']);
            Route::apiResource('shifts', Admin\ShiftController::class);
            Route::apiResource('policies', Admin\SelfiePolicyController::class);
            Route::apiResource('departments', Admin\DepartmentController::class)->except('show');
            Route::apiResource('holidays', Admin\HolidayController::class)->only(['index', 'store', 'destroy']);

            Route::get('announcements', [Admin\AnnouncementController::class, 'index']);
            Route::post('announcements', [Admin\AnnouncementController::class, 'store']);

            Route::get('audit', [Admin\AuditLogController::class, 'index']);
            Route::post('audit/verify', [Admin\AuditLogController::class, 'verify']);

            Route::get('offline', [Admin\OfflineReviewController::class, 'index']);
            Route::post('offline/{submission}/approve', [Admin\OfflineReviewController::class, 'approve']);
            Route::post('offline/{submission}/reject', [Admin\OfflineReviewController::class, 'reject']);

            Route::get('settings', [Admin\SettingsController::class, 'show']);
            Route::put('settings', [Admin\SettingsController::class, 'update']);
        });
    });
});
