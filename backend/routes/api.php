<?php

use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\LocationController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\SelfieController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

    Route::middleware(['auth:sanctum', 'device'])->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::put('me/fcm-token', [AuthController::class, 'updateFcmToken']);
        Route::get('me', [ProfileController::class, 'me']);

        Route::post('attendance/check-in', [AttendanceController::class, 'checkIn']);
        Route::post('attendance/check-out', [AttendanceController::class, 'checkOut']);
        Route::get('attendance/history', [AttendanceController::class, 'history']);

        Route::post('location/ping', [LocationController::class, 'ping'])->middleware('throttle:30,1');
        Route::get('exits', [LocationController::class, 'exits']);
        Route::post('exits/{exit}/reason', [LocationController::class, 'submitReason']);

        Route::get('selfies/pending', [SelfieController::class, 'pending']);
        Route::post('selfies/{selfieRequest}', [SelfieController::class, 'submit']);
    });
});
