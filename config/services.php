<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'ippanel' => [
    'base_url'    => env('IPPANEL_BASE_URL', 'https://edge.ippanel.com/v1'),
    'api_key'     => env('IPPANEL_API_KEY'),
    'from'        => env('IPPANEL_FROM'),
    'otp_pattern' => env('IPPANEL_OTP_PATTERN'),
    'otp_param'   => env('IPPANEL_OTP_PARAM', 'code'),
    'otp_name_param' => env('IPPANEL_OTP_NAME_PARAM'),
    'otp_name_value' => 'کاربر گرامی',

        // کد patternهای تأییدشده در پنل IPPanel؛ پارامترها: %doctor% %date% %time%
        // خالی بودن کد یعنی همان پیامک ارسال نمی‌شود
        'patterns' => [
            'booked' => env('IPPANEL_PATTERN_BOOKED'),
            'cancelled' => env('IPPANEL_PATTERN_CANCELLED'),
            'reminder' => env('IPPANEL_PATTERN_REMINDER'),
        ],
    ],

];
