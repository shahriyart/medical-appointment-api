<?php

namespace App\Rules;

use App\Support\PhoneNumber;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** شماره باید دقیقاً به شکل 09xxxxxxxxx باشد (همان فرمتی که OTP با آن کاربر را پیدا می‌کند). */
class NormalizedPhone implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || PhoneNumber::normalize($value) !== $value) {
            $fail('شماره را به‌صورت 09xxxxxxxxx و با ارقام انگلیسی وارد کنید.');
        }
    }
}
