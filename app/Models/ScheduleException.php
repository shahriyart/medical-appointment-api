<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * type=off: مرخصی (بدون ساعت = کل روز، با ساعت = مرخصی ساعتی)
 * type=custom: ساعت کاری جایگزین در همان تاریخ
 */
class ScheduleException extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    /**
     * نوبت‌های فعال (confirmed یا hold معتبر) که زیر مرخصی افتاده‌اند.
     * ثبت مرخصی نوبت‌های موجود را لغو نمی‌کند؛ این عدد فقط برای هشدار است.
     */
    public function conflictingAppointmentsCount(): int
    {
        if ($this->type !== 'off') {
            return 0;
        }

        $tz = config('booking.timezone');
        $day = $this->date->format('Y-m-d');

        if (filled($this->start_time) && filled($this->end_time)) {
            $from = Carbon::parse("{$day} {$this->start_time}", $tz);
            $to = Carbon::parse("{$day} {$this->end_time}", $tz);
        } else {
            $from = Carbon::parse($day, $tz)->startOfDay();
            $to = $from->copy()->addDay();
        }

        return Appointment::query()
            ->active(now())
            ->where('doctor_id', $this->doctor_id)
            ->where('starts_at', '<', $to->copy()->utc())
            ->where('ends_at', '>', $from->copy()->utc())
            ->count();
    }
}
