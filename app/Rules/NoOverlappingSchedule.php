<?php

namespace App\Rules;

use App\Models\DoctorSchedule;
use Carbon\Carbon;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Throwable;

/** روی ساعت پایان اعمال می‌شود: پایان بعد از شروع، و بدون هم‌پوشانی با بازه‌های دیگر همان پزشک و همان روز. */
class NoOverlappingSchedule implements ValidationRule
{
    public function __construct(
        private int|string $doctorId,
        private mixed $day,
        private ?string $start,
        private ?int $ignoreId = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->day === null || $this->day === '' || blank($this->start) || blank($value)) {
            return;
        }

        try {
            $start = Carbon::parse($this->start)->format('H:i:s');
            $end = Carbon::parse($value)->format('H:i:s');
        } catch (Throwable) {
            $fail('ساعت معتبر نیست.');

            return;
        }

        if ($end <= $start) {
            $fail('ساعت پایان باید بعد از ساعت شروع باشد.');

            return;
        }

        $overlaps = DoctorSchedule::query()
            ->where('doctor_id', $this->doctorId)
            ->where('day_of_week', (int) $this->day)
            ->when($this->ignoreId, fn ($q) => $q->whereKeyNot($this->ignoreId))
            ->where('start_time', '<', $end)
            ->where('end_time', '>', $start)
            ->exists();

        if ($overlaps) {
            $fail('این بازه با برنامه‌ی دیگری در همان روز هم‌پوشانی دارد.');
        }
    }
}
