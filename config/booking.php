<?php

return [
    // منطقه‌ی زمانی کلینیک: ساعت‌های doctor_schedules و استثناها بر اساس آن تفسیر می‌شوند
    // و خروجی API با آن نمایش داده می‌شود. (app.timezone باید UTC بماند.)
    'timezone' => env('BOOKING_TIMEZONE', 'Asia/Tehran'),

    // حداقل فاصله‌ی رزرو از «الان» (دقیقه)
    'min_lead_minutes' => (int) env('BOOKING_MIN_LEAD_MINUTES', 60),

    // طول اسلات وقتی استثنای custom برای روزی است که برنامه‌ی هفتگی ندارد
    'default_slot_minutes' => 15,

    // حداکثر تعداد روزِ بازه‌ی from..to (با احتساب هر دو سر)
    'max_range_days' => 31,

    // مدت رزرو موقت (در مرحله‌ی رزرو استفاده می‌شود)
    'hold_minutes' => 10,

    'max_active_appointments' => 3,
    'cancel_deadline_minutes' => 120,

    // مقدار پیش‌فرض تنظیمات یادآوری؛ ادمین از پنل (اعلان‌های پیامکی) آن را عوض می‌کند
    'reminder_enabled' => true,
    'reminder_minutes' => 120,
];
