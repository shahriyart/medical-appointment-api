<?php

namespace App\Contracts;

interface PatternSms
{
    /**
     * ارسال پیامک الگویی (pattern). متن در پنل پیامک تأیید شده و فقط پارامترها می‌آیند.
     *
     * @param  array<string,string>  $params
     */
    public function sendPattern(string $mobileE164, string $patternCode, array $params): bool;
}
