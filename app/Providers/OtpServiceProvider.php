<?php

namespace App\Providers;

use App\Contracts\PatternSms;
use App\Contracts\SmsSender;
use App\Services\IpPanelSms;
use App\Services\Sms\LogSms;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class OtpServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PatternSms::class, fn ($app) => $app->make(
            config('otp.sms_driver') === 'log' && ! $app->isProduction()
                ? LogSms::class
                : IpPanelSms::class
        ));

        $this->app->bind(SmsSender::class, fn ($app) => $app->make(
            config('otp.sms_driver') === 'log' && ! $app->isProduction()
                ? LogSms::class
                : IpPanelSms::class
        ));
    }

    public function boot(): void
    {
        // سقف بر اساس IP؛ اپراتورهای موبایل IP مشترک دارند، پس خیلی سخت‌گیر نیست
        RateLimiter::for('otp-send', fn (Request $request) => Limit::perHour(30)->by($request->ip()));
        RateLimiter::for('otp-verify', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));
    }
}
