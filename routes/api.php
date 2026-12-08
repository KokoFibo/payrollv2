<?php

use App\Http\Controllers\AttendanceApiController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/presensi/{source}')
    ->middleware(['attendance.token', 'throttle:60,1'])
    ->group(function (): void {
        Route::get('/attendance', [AttendanceApiController::class, 'dashboard']);
        Route::post('/attendance/clock', [AttendanceApiController::class, 'clock']);
        Route::get('/attendance/month', [AttendanceApiController::class, 'month']);
    });
