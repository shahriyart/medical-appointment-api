<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::call(fn () => Artisan::call('appointments:release-expired'))
    ->name('appointments:release-expired')
    ->everyMinute()
    ->withoutOverlapping(5);

Schedule::call(fn () => Artisan::call('appointments:send-reminders'))
    ->name('appointments:send-reminders')
    ->everyMinute()
    ->withoutOverlapping(5);

Schedule::call(fn () => Artisan::call('sanctum:prune-expired', ['--hours' => 24]))
    ->name('sanctum:prune-expired')
    ->daily();

Schedule::call(fn () => Artisan::call('queue:prune-failed', ['--hours' => 168]))
    ->name('queue:prune-failed')
    ->daily();

Schedule::call(fn () => file_put_contents(
    storage_path('logs/heartbeat.txt'), now()->toIso8601String()
))->name('heartbeat')->everyMinute();

Artisan::command('queue:ping', function () {
    dispatch(function () {
        logger()->warning('queue ping ok');
    });
});