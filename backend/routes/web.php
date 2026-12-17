<?php

use App\Http\Controllers\KioskController;
use App\Http\Controllers\PayslipController;
use Illuminate\Support\Facades\Route;

/*
| This server is the API for the Flutter app (/api/v1) and for the admin dashboard
| web app (/api/v1/admin). The admin panel itself lives in the separate "dashboard" project.
*/
Route::get('/', fn () => response()->json([
    'name' => config('app.name'),
    'api' => url('/api/v1'),
    'admin_api' => url('/api/v1/admin'),
    'status' => 'ok',
]));

// QR kiosk: a tablet at the door shows a code that changes every 30 seconds. The token in the link is the secret.
Route::get('kiosk/{token}', [KioskController::class, 'show'])->name('kiosk.show');
Route::get('kiosk/{token}/code', [KioskController::class, 'code'])->name('kiosk.code')->middleware('throttle:30,1');

// Monthly summary PDF for an employee; the app gets a short-lived signed link.
Route::get('payslip/{user}/{month}', PayslipController::class)->name('payslip')->middleware('signed')
    ->where('month', '\d{4}-\d{2}');

// Swagger UI for the API document Scramble generates (/docs/api.json). Same access rule as /docs/api.
Route::view('docs/swagger', 'docs.swagger')->name('docs.swagger')->middleware(config('scramble.middleware'));
