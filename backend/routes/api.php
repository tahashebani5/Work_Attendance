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
