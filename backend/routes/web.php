<?php

use App\Http\Controllers\Admin\AnnouncementController;
use App\Http\Controllers\Admin\OfflineReviewController;
use App\Http\Controllers\Admin\OnBehalfController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\AreaExitController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DepartmentController;
use App\Http\Controllers\Admin\EmployeeController;
use App\Http\Controllers\Admin\EmployeeRequestController;
use App\Http\Controllers\Admin\HolidayController;
use App\Http\Controllers\Admin\MonthlyReportController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\SelfieController;
use App\Http\Controllers\Admin\SelfiePolicyController;
use App\Http\Controllers\Admin\ShiftAssignmentController;
use App\Http\Controllers\Admin\ShiftController;
use App\Http\Controllers\Admin\WorkLocationController;
use App\Http\Controllers\KioskController;
use App\Http\Controllers\PayslipController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');

// QR kiosk: a tablet at the door shows a code that changes every 30 seconds. The token in the link is the secret.
Route::get('kiosk/{token}', [KioskController::class, 'show'])->name('kiosk.show');
Route::get('kiosk/{token}/code', [KioskController::class, 'code'])->name('kiosk.code')->middleware('throttle:30,1');

// Monthly summary PDF for an employee; the app gets a short-lived signed link.
Route::get('payslip/{user}/{month}', PayslipController::class)->name('payslip')->middleware('signed')
    ->where('month', '\d{4}-\d{2}');

// Swagger UI for the API document Scramble generates (/docs/api.json). Same access rule as /docs/api.
Route::view('docs/swagger', 'docs.swagger')->name('docs.swagger')->middleware(config('scramble.middleware'));

Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('lang/{lang}', [AuthController::class, 'language'])->whereIn('lang', ['en', 'ar'])->name('lang');

    Route::get('login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');

    // Admins and department managers (managers only see their own departments).
    Route::middleware(['auth', 'admin'])->group(function () {
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/', DashboardController::class)->name('dashboard');

        Route::get('employees', [EmployeeController::class, 'index'])->name('employees.index');

        Route::get('exits', [AreaExitController::class, 'index'])->name('exits.index');
        Route::post('exits/{exit}/review', [AreaExitController::class, 'review'])->name('exits.review');

        Route::get('requests', [EmployeeRequestController::class, 'index'])->name('requests.index');
        Route::post('requests/{employeeRequest}/review', [EmployeeRequestController::class, 'review'])->name('requests.review');
        Route::get('requests/{employeeRequest}/attachment', [EmployeeRequestController::class, 'attachment'])->name('requests.attachment');

        Route::get('selfies', [SelfieController::class, 'index'])->name('selfies.index');
        Route::get('photo', [SelfieController::class, 'photo'])->name('photo');

        Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('reports/monthly', [MonthlyReportController::class, 'index'])->name('reports.monthly');
        Route::get('reports/{attendance}', [ReportController::class, 'show'])->name('reports.show');

        // Settings: admins only.
        Route::middleware('admin.full')->group(function () {
            Route::post('employees/photo-rule', [SettingsController::class, 'photoRule'])->name('employees.photo-rule');
            Route::resource('employees', EmployeeController::class)->except(['index', 'show', 'destroy']);
            Route::post('employees/{employee}/on-behalf', [OnBehalfController::class, 'store'])->name('on-behalf.store');
            Route::post('employees/{employee}/assignments', [ShiftAssignmentController::class, 'store'])->name('assignments.store');
            Route::delete('assignments/{assignment}', [ShiftAssignmentController::class, 'destroy'])->name('assignments.destroy');
            Route::post('devices/{device}/approve', [EmployeeController::class, 'approveDevice'])->name('devices.approve');
            Route::delete('devices/{device}', [EmployeeController::class, 'removeDevice'])->name('devices.destroy');

            Route::resource('locations', WorkLocationController::class)->except('show');
            Route::post('locations/{location}/kiosk', [WorkLocationController::class, 'newKioskLink'])->name('locations.kiosk');
            Route::resource('shifts', ShiftController::class)->except('show');
            Route::resource('policies', SelfiePolicyController::class)->except('show');
            Route::resource('departments', DepartmentController::class)->only(['index', 'store', 'update', 'destroy']);
            Route::resource('holidays', HolidayController::class)->only(['index', 'store', 'destroy']);

            Route::get('announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
            Route::post('announcements', [AnnouncementController::class, 'store'])->name('announcements.store');

            Route::get('audit', [AuditLogController::class, 'index'])->name('audit.index');
            Route::post('audit/verify', [AuditLogController::class, 'verify'])->name('audit.verify');
            Route::get('offline', [OfflineReviewController::class, 'index'])->name('offline.index');
            Route::post('offline/{submission}/approve', [OfflineReviewController::class, 'approve'])->name('offline.approve');
            Route::post('offline/{submission}/reject', [OfflineReviewController::class, 'reject'])->name('offline.reject');
            Route::get('settings', [SettingsController::class, 'edit'])->name('settings.edit');
            Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
        });
    });
});
