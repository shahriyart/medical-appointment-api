<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Schedule::call دستور را داخل همان پروسه اجرا می‌کند و به proc_open
// (که روی بسیاری از هاست‌های اشتراکی غیرفعال است) نیاز ندارد.
Schedule::call(fn () => Artisan::call('appointments:release-expired'))
    ->name('appointments:release-expired')
    ->everyMinute()
    ->withoutOverlapping(5);