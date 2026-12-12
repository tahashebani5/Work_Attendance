<?php

use App\Http\Controllers\Admin\AreaExitController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EmployeeController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\SelfieController;
use App\Http\Controllers\Admin\SelfiePolicyController;
use App\Http\Controllers\Admin\ShiftController;
use App\Http\Controllers\Admin\WorkLocationController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');

Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('lang/{lang}', [AuthController::class, 'language'])->whereIn('lang', ['en', 'ar'])->name('lang');

    Route::get('login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');

    Route::middleware(['auth', 'admin'])->group(function () {
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/', DashboardController::class)->name('dashboard');

        Route::resource('employees', EmployeeController::class)->except(['show', 'destroy']);
        Route::post('devices/{device}/approve', [EmployeeController::class, 'approveDevice'])->name('devices.approve');
        Route::delete('devices/{device}', [EmployeeController::class, 'removeDevice'])->name('devices.destroy');

        Route::resource('locations', WorkLocationController::class)->except('show');
        Route::resource('shifts', ShiftController::class)->except('show');
        Route::resource('policies', SelfiePolicyController::class)->except('show');

        Route::get('exits', [AreaExitController::class, 'index'])->name('exits.index');
        Route::post('exits/{exit}/review', [AreaExitController::class, 'review'])->name('exits.review');

        Route::get('selfies', [SelfieController::class, 'index'])->name('selfies.index');
        Route::get('photo', [SelfieController::class, 'photo'])->name('photo');

        Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('reports/{attendance}', [ReportController::class, 'show'])->name('reports.show');
    });
});
