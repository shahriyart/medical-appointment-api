<?php

return [
    // فقط برای ساخت اولین ادمین با `php artisan admin:bootstrap`؛ بعد از استفاده از .env پاک شود.
    'bootstrap_admin' => [
        'name' => env('ADMIN_NAME'),
        'email' => env('ADMIN_EMAIL'),
        'phone' => env('ADMIN_PHONE'),
        'password' => env('ADMIN_PASSWORD'),
    ],
];
