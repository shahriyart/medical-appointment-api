<?php

use App\Http\Controllers\Api\AppointmentController;
use App\Http\Controllers\Api\DoctorSlotController;
use Illuminate\Support\Facades\Route;

// عمومی (بدون لاگین) — مرور اسلات‌ها قبل از ورود هم ممکن است
Route::get('/doctors/{doctor}/slots', DoctorSlotController::class)
    ->middleware('throttle:60,1')
    ->name('doctors.slots');

Route::middleware(['auth:sanctum', 'throttle:60,1'])
    ->prefix('appointments')
    ->name('appointments.')
    ->controller(AppointmentController::class)
    ->group(function () {
        // سقف جدا (پیشوند hold) تا کسی نتواند اسلات‌ها را انبوه نگه دارد
        Route::post('/hold', 'hold')->middleware('throttle:10,1,hold')->name('hold');
        Route::post('/{appointment}/confirm', 'confirm')->name('confirm');
        Route::post('/{appointment}/cancel', 'cancel')->name('cancel');
        Route::get('/mine', 'mine')->name('mine');
    });
