<?php

use App\Http\Controllers\Api\AppointmentController;
use App\Http\Controllers\Api\DoctorController;
use App\Http\Controllers\Api\DoctorSlotController;
use App\Http\Controllers\Api\OtpAuthController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\PatientProfileController;

// عمومی (بدون لاگین) — مرور اسلات‌ها قبل از ورود هم ممکن است
Route::controller(DoctorController::class)
    ->prefix('doctors')
    ->middleware('throttle:60,1')
    ->name('doctors.')
    ->group(function () {
        Route::get('/', 'index')->name('index');
        // باید قبل از /{doctor} باشد
        Route::get('/specialties', 'specialties')->name('specialties');
        Route::get('/{doctor}', 'show')->whereNumber('doctor')->name('show');
    });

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

Route::prefix('auth')
    ->name('auth.')
    ->controller(OtpAuthController::class)
    ->group(function () {
        Route::post('/otp/send', 'send')->middleware('throttle:otp-send')->name('otp.send');
        Route::post('/otp/verify', 'verify')->middleware('throttle:otp-verify')->name('otp.verify');

        Route::middleware(['auth:sanctum', 'throttle:60,1'])->group(function () {
            Route::get('/me', 'me')->name('me');
            Route::post('/logout', 'logout')->name('logout');
        });
    });

Route::middleware(['auth:sanctum', 'throttle:60,1'])
    ->prefix('patient/profile')
    ->controller(PatientProfileController::class)
    ->group(function () {
        Route::get('/', 'show');
        Route::patch('/', 'update');
    });    
