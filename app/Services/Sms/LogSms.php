<?php

namespace App\Services\Sms;

use App\Contracts\PatternSms;
use App\Contracts\SmsSender;
use Illuminate\Support\Facades\Log;

/** فقط برای توسعه‌ی محلی: کد را در لاگ می‌نویسد. */
class LogSms implements PatternSms, SmsSender
{
    public function sendOtp(string $mobileE164, string $code): bool
    {
        Log::info("OTP for {$mobileE164}: {$code}");

        return true;
    }

    public function sendPattern(string $mobileE164, string $patternCode, array $params): bool
    {
        Log::info("SMS pattern {$patternCode} to {$mobileE164}: ".json_encode($params, JSON_UNESCAPED_UNICODE));

        return true;
    }
}
