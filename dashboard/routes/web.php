<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\SetupController;
use App\Http\Controllers\SystemController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::get('login', [AuthController::class, 'show'])->name('login');
Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');

// Admins and department managers (managers only see their own departments).
Route::middleware('api.session')->group(function () {
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('account/password', [AuthController::class, 'editPassword'])->name('password.edit');
    Route::put('account/password', [AuthController::class, 'updatePassword'])->name('password.update');

    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('employees', [EmployeeController::class, 'index'])->name('employees.index');
    Route::get('employees/{id}', [EmployeeController::class, 'show'])->whereNumber('id')->name('employees.show');

    Route::get('exits', [ReviewController::class, 'exits'])->name('exits.index');
    Route::post('exits/{id}/review', [ReviewController::class, 'reviewExit'])->name('exits.review');

    Route::get('requests', [ReviewController::class, 'requests'])->name('requests.index');
    Route::post('requests/{id}/review', [ReviewController::class, 'reviewRequest'])->name('requests.review');
    Route::get('requests/{id}/attachment', [ReviewController::class, 'attachment'])->name('requests.attachment');

    Route::get('selfies', [ReviewController::class, 'selfies'])->name('selfies.index');
    Route::get('media/photo', [ReviewController::class, 'photo'])->name('media.photo');

    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('reports/monthly', [ReportController::class, 'monthly'])->name('reports.monthly');
    Route::get('reports/{id}', [ReportController::class, 'show'])->whereNumber('id')->name('reports.show');
});

// Admins only.
Route::middleware('api.session:admin')->group(function () {
    Route::get('employees/create', [EmployeeController::class, 'create'])->name('employees.create');
    Route::post('employees', [EmployeeController::class, 'store'])->name('employees.store');
    Route::post('employees/photo-rule', [EmployeeController::class, 'photoRule'])->name('employees.photo-rule');
    Route::get('employees/{id}/edit', [EmployeeController::class, 'edit'])->name('employees.edit');
    Route::put('employees/{id}', [EmployeeController::class, 'update'])->name('employees.update');
    Route::post('employees/{id}/on-behalf', [EmployeeController::class, 'onBehalf'])->name('employees.on-behalf');
    Route::post('employees/{id}/assignments', [EmployeeController::class, 'addAssignment'])->name('assignments.store');
    Route::delete('assignments/{assignment}', [EmployeeController::class, 'removeAssignment'])->name('assignments.destroy');
    Route::post('devices/{device}/approve', [EmployeeController::class, 'approveDevice'])->name('devices.approve');
    Route::delete('devices/{device}', [EmployeeController::class, 'removeDevice'])->name('devices.destroy');

    Route::get('locations', [SetupController::class, 'locations'])->name('locations.index');
    Route::get('locations/create', [SetupController::class, 'createLocation'])->name('locations.create');
    Route::post('locations', [SetupController::class, 'storeLocation'])->name('locations.store');
    Route::get('locations/{id}/edit', [SetupController::class, 'editLocation'])->name('locations.edit');
    Route::put('locations/{id}', [SetupController::class, 'updateLocation'])->name('locations.update');
    Route::delete('locations/{id}', [SetupController::class, 'destroyLocation'])->name('locations.destroy');
    Route::post('locations/{id}/kiosk', [SetupController::class, 'kiosk'])->name('locations.kiosk');

    Route::get('shifts', [SetupController::class, 'shifts'])->name('shifts.index');
    Route::post('shifts', [SetupController::class, 'saveShift'])->name('shifts.store');
    Route::put('shifts/{id}', [SetupController::class, 'saveShift'])->name('shifts.update');
    Route::delete('shifts/{id}', [SetupController::class, 'destroyShift'])->name('shifts.destroy');

    Route::get('policies', [SetupController::class, 'policies'])->name('policies.index');
    Route::post('policies', [SetupController::class, 'savePolicy'])->name('policies.store');
    Route::put('policies/{id}', [SetupController::class, 'savePolicy'])->name('policies.update');
    Route::delete('policies/{id}', [SetupController::class, 'destroyPolicy'])->name('policies.destroy');

    Route::get('departments', [SetupController::class, 'departments'])->name('departments.index');
    Route::post('departments', [SetupController::class, 'saveDepartment'])->name('departments.store');
    Route::put('departments/{id}', [SetupController::class, 'saveDepartment'])->name('departments.update');
    Route::delete('departments/{id}', [SetupController::class, 'destroyDepartment'])->name('departments.destroy');

    Route::get('holidays', [SetupController::class, 'holidays'])->name('holidays.index');
    Route::post('holidays', [SetupController::class, 'storeHoliday'])->name('holidays.store');
    Route::delete('holidays/{id}', [SetupController::class, 'destroyHoliday'])->name('holidays.destroy');

    Route::get('announcements', [SystemController::class, 'announcements'])->name('announcements.index');
    Route::post('announcements', [SystemController::class, 'sendAnnouncement'])->name('announcements.store');

    Route::get('offline', [ReviewController::class, 'offline'])->name('offline.index');
    Route::post('offline/{id}/approve', [ReviewController::class, 'approveOffline'])->name('offline.approve');
    Route::post('offline/{id}/reject', [ReviewController::class, 'rejectOffline'])->name('offline.reject');

    Route::get('audit', [SystemController::class, 'audit'])->name('audit.index');
    Route::post('audit/verify', [SystemController::class, 'verifyAudit'])->name('audit.verify');

    Route::get('settings', [SystemController::class, 'settings'])->name('settings.edit');
    Route::put('settings', [SystemController::class, 'saveSettings'])->name('settings.update');
});
