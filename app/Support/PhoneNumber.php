<?php

namespace App\Support;

final class PhoneNumber
{
    public static function toEnglishDigits(string $value): string
    {
        return str_replace(
            ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹', '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'],
            ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
            $value,
        );
    }

    /** خروجی: 09xxxxxxxxx یا null */
    public static function normalize(string $input): ?string
    {
        $value = preg_replace('/[\s\-()]/', '', self::toEnglishDigits($input));
        $value = preg_replace('/^(?:\+98|0098|98(?=9\d{9}$))/', '0', $value);

        if (preg_match('/^9\d{9}$/D', $value)) {
            $value = '0'.$value;
        }

        return preg_match('/^09\d{9}$/D', $value) ? $value : null;
    }

    public static function toE164(string $normalized): string
    {
        return '+98'.substr($normalized, 1);
    }
}
