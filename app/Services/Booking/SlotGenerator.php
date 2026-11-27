<?php

namespace App\Services\Booking;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * تولید اسلات‌های خالی یک پزشک در بازه‌ی from..to (تاریخ میلادی، به وقت کلینیک، شامل دو سر).
 *
 * تعداد کوئری برای هر بازه‌ای (حتی ۳۰ روز) ثابت و برابر ۳ است:
 *   1) doctor_schedules   2) schedule_exceptions   3) appointments
 * هیچ کوئری داخل حلقه‌ی روزها یا اسلات‌ها نیست؛ همه‌چیز در حافظه محاسبه می‌شود.
 *
 * ignoreAppointments: شبکه‌ی اسلات‌های پزشک بدون درنظرگرفتن نوبت‌ها (کوئری سوم اجرا نمی‌شود).
 */
class SlotGenerator
{
    /**
     * @return list<array{starts_at:DateTimeImmutable, ends_at:DateTimeImmutable}> زمان‌ها به UTC
     */
    public function generate(
        int $doctorId,
        string $fromDate,
        string $toDate,
        bool $ignoreAppointments = false,
    ): array
    {
        $tz = new DateTimeZone(config('booking.timezone'));

        // بازه‌ی UTC معادل [from 00:00, to+1 00:00) به وقت کلینیک
        $rangeStart = (new DateTimeImmutable($fromDate.' 00:00:00', $tz))->getTimestamp();
        $rangeEnd = (new DateTimeImmutable($toDate.' 00:00:00', $tz))->modify('+1 day')->getTimestamp();

        $nowTs = Carbon::now()->getTimestamp();
        $earliestTs = $nowTs + ((int) config('booking.min_lead_minutes')) * 60;

        // 1) برنامه‌ی هفتگی
        $weekly = DB::table('doctor_schedules')
            ->where('doctor_id', $doctorId)
            ->where('is_active', true)
            ->orderBy('day_of_week')
            ->orderBy('start_time')
            ->get(['day_of_week', 'start_time', 'end_time', 'slot_minutes'])
            ->map(fn ($r) => (array) $r)
            ->all();

        // 2) استثناها — تاریخ‌ها میلادی و به وقت کلینیک‌اند
        $exceptions = DB::table('schedule_exceptions')
            ->where('doctor_id', $doctorId)
            ->whereBetween('date', [$fromDate, $toDate])
            ->get(['date', 'type', 'start_time', 'end_time'])
            ->map(fn ($r) => (array) $r)
            ->all();

        // 3) نوبت‌های اشغال‌کننده
        $busy = $ignoreAppointments ? [] : $this->busyIntervals($doctorId, $rangeStart, $rangeEnd, $nowTs);

        return (new SlotCalculator(config('booking.timezone'), (int) config('booking.default_slot_minutes')))
            ->compute($weekly, $exceptions, $busy, $fromDate, $toDate, $earliestTs);
    }

    /**
     * نوبت‌های غیرلغوشده‌ی هم‌پوشان با بازه + holdهای منقضی‌نشده (pending منقضی‌شده نادیده گرفته می‌شود)
     *
     * @return list<array{0:int,1:int}>
     */
    private function busyIntervals(int $doctorId, int $rangeStart, int $rangeEnd, int $nowTs): array
    {
        $nowUtc = gmdate('Y-m-d H:i:s', $nowTs);
        $utc = new DateTimeZone('UTC');

        return DB::table('appointments')
            ->where('doctor_id', $doctorId)
            ->where('status', '!=', 'cancelled')
            ->where('starts_at', '<', gmdate('Y-m-d H:i:s', $rangeEnd))
            ->where('ends_at', '>', gmdate('Y-m-d H:i:s', $rangeStart))
            ->where(function ($q) use ($nowUtc) {
                $q->where('status', '!=', 'pending')
                    ->orWhereNull('hold_expires_at')
                    ->orWhere('hold_expires_at', '>', $nowUtc);
            })
            ->get(['starts_at', 'ends_at'])
            ->map(fn ($r) => [
                (new DateTimeImmutable($r->starts_at, $utc))->getTimestamp(),
                (new DateTimeImmutable($r->ends_at, $utc))->getTimestamp(),
            ])
            ->all();
    }
}
