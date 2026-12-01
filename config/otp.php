<?php

return [
    // ippanel | log (log فقط خارج از production اعمال می‌شود)
    'sms_driver' => env('SMS_DRIVER', 'ippanel'),

    'length' => 6,
    'ttl_seconds' => 120,
    'resend_seconds' => 60,
    'max_attempts' => 5,
    'max_per_hour' => 5,                                        // برای هر شماره
    'max_global_per_hour' => (int) env('OTP_GLOBAL_HOURLY', 200), // سقف مصرف اعتبار پیامک
    'token_days' => 90,
];
