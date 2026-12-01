<?php

namespace App\Services\Sms;

use App\Contracts\SmsSender;
use Illuminate\Support\Facades\Log;

/** فقط برای توسعه‌ی محلی: کد را در لاگ می‌نویسد. */
class LogSms implements SmsSender
{
    public function sendOtp(string $mobileE164, string $code): bool
    {
        Log::info("OTP for {$mobileE164}: {$code}");

        return true;
    }
}
