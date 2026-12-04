<?php

namespace App\Rules;

use Carbon\Carbon;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Throwable;

class EndAfterStart implements ValidationRule
{
    public function __construct(private ?string $start) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (blank($this->start) || blank($value)) {
            return;
        }

        try {
            $ok = Carbon::parse($value)->format('H:i:s') > Carbon::parse($this->start)->format('H:i:s');
        } catch (Throwable) {
            $ok = false;
        }

        if (! $ok) {
            $fail('ساعت پایان باید بعد از ساعت شروع باشد.');
        }
    }
}
