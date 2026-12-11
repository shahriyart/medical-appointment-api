<?php

namespace App\Support;

use App\Models\Setting;

/** تنظیمات پیامک یادآوری که ادمین از پنل عوض می‌کند. */
final class NotificationSettings
{
    public const MIN_MINUTES = 30;

    public const MAX_MINUTES = 10080; // ۷ روز

    public static function reminderEnabled(): bool
    {
        return (bool) (Setting::read('reminder_enabled') ?? config('booking.reminder_enabled', true));
    }

    /** چند دقیقه قبل از شروع نوبت یادآوری برود */
    public static function reminderMinutes(): int
    {
        $value = (int) (Setting::read('reminder_minutes') ?? config('booking.reminder_minutes', 120));

        return max(self::MIN_MINUTES, min(self::MAX_MINUTES, $value));
    }

    public static function save(bool $enabled, int $minutes): void
    {
        Setting::write('reminder_enabled', $enabled);
        Setting::write('reminder_minutes', max(self::MIN_MINUTES, min(self::MAX_MINUTES, $minutes)));
    }
}
