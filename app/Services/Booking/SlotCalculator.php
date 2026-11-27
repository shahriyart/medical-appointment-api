<?php

namespace App\Services\Booking;

use DateTimeImmutable;
use DateTimeZone;

/**
 * هسته‌ی محاسبه‌ی اسلات — کاملاً خالص (بدون دیتابیس، بدون Eloquent، بدون Carbon).
 * همه‌ی ورودی‌ها آرایه/عدد هستند، پس بدون بوت‌کردن لاراول هم تست‌پذیر است.
 *
 * قراردادها:
 * - ساعت‌های برنامه‌ی هفتگی و استثناها «ساعت دیواری» در منطقه‌ی زمانی کلینیک‌اند.
 * - طول اسلات به ثانیه‌ی واقعی (UTC) سنجیده می‌شود؛ پس در روز تغییر ساعت هم
 *   هر اسلات دقیقاً slot_minutes طول دارد (بازه‌ی ساعت دیواری ممکن است کوتاه/بلند شود).
 * - day_of_week: 0 = شنبه ... 6 = جمعه.
 * - ردیف‌های برنامه‌ی هفتگی‌ی یک پزشک در یک روز نباید هم‌پوشانی داشته باشند.
 */
final class SlotCalculator
{
    private DateTimeZone $tz;

    private DateTimeZone $utc;

    public function __construct(
        string $timezone = 'Asia/Tehran',
        private readonly int $defaultSlotMinutes = 15,
    ) {
        $this->tz = new DateTimeZone($timezone);
        $this->utc = new DateTimeZone('UTC');
    }

    /**
     * @param  list<array{day_of_week:int|string, start_time:string, end_time:string, slot_minutes:int|string}>  $weekly
     * @param  list<array{date:string, type:string, start_time:?string, end_time:?string}>  $exceptions
     *         type = off: بدون ساعت => کل روز تعطیل؛ با ساعت => همان بازه تعطیل (مرخصی وسط روز)
     *         type = custom: جایگزین کامل برنامه‌ی هفتگی همان تاریخ با بازه‌ی داده‌شده
     * @param  list<array{0:int,1:int}>  $busy  بازه‌های اشغال (unix timestamp شروع/پایان): نوبت‌ها و holdهای معتبر
     * @param  string  $fromDate  Y-m-d (به وقت کلینیک، شامل)
     * @param  string  $toDate  Y-m-d (به وقت کلینیک، شامل)
     * @param  int  $earliestTs  اسلات‌هایی که شروعشان قبل از این لحظه است حذف می‌شوند (now + حداقل فاصله)
     * @return list<array{starts_at:DateTimeImmutable, ends_at:DateTimeImmutable}>  به UTC و مرتب‌شده
     */
    public function compute(
        array $weekly,
        array $exceptions,
        array $busy,
        string $fromDate,
        string $toDate,
        int $earliestTs,
    ): array {
        $weeklyByDow = [];
        foreach ($weekly as $row) {
            $weeklyByDow[(int) $row['day_of_week']][] = $row;
        }

        $blocked = $busy;
        $closedDates = [];
        $customByDate = [];

        foreach ($exceptions as $ex) {
            $date = substr((string) $ex['date'], 0, 10);
            $start = $ex['start_time'] ?? null;
            $end = $ex['end_time'] ?? null;

            if (($ex['type'] ?? 'off') === 'custom') {
                if ($start !== null && $end !== null) {
                    $customByDate[$date][] = [$start, $end];
                }

                continue;
            }

            if ($start === null || $end === null) {
                $closedDates[$date] = true;

                continue;
            }

            $s = $this->ts($date, $start);
            $e = $this->ts($date, $end);
            if ($e > $s) {
                $blocked[] = [$s, $e];
            }
        }

        $merged = $this->mergeIntervals($blocked);

        // پیمایش تاریخ‌ها فقط با حساب تقویمی (UTC) تا مشکل ساعت ۰۰:۰۰ ناموجود در تغییر ساعت پیش نیاید
        $cursor = new DateTimeImmutable($fromDate.' 00:00:00', $this->utc);
        $last = new DateTimeImmutable($toDate.' 00:00:00', $this->utc);

        /** @var array<int,int> $slots start => end */
        $slots = [];

        while ($cursor <= $last) {
            $date = $cursor->format('Y-m-d');
            $dow = ((int) $cursor->format('w') + 1) % 7; // PHP: 0=یکشنبه  =>  ما: 0=شنبه

            if (! isset($closedDates[$date])) {
                $rows = $weeklyByDow[$dow] ?? [];

                if (isset($customByDate[$date])) {
                    $minutes = $rows !== [] ? (int) $rows[0]['slot_minutes'] : $this->defaultSlotMinutes;
                    $windows = array_map(fn (array $w) => [$w[0], $w[1], $minutes], $customByDate[$date]);
                } else {
                    $windows = array_map(
                        fn (array $r) => [$r['start_time'], $r['end_time'], (int) $r['slot_minutes']],
                        $rows,
                    );
                }

                foreach ($windows as [$startTime, $endTime, $minutes]) {
                    if ($minutes <= 0) {
                        continue;
                    }

                    $windowStart = $this->ts($date, $startTime);
                    $windowEnd = $this->ts($date, $endTime);
                    $step = $minutes * 60;

                    // آخرین اسلات فقط اگر کامل داخل بازه جا شود
                    for ($t = $windowStart; $t + $step <= $windowEnd; $t += $step) {
                        if ($t < $earliestTs) {
                            continue;
                        }
                        if ($this->isBlocked($t, $t + $step, $merged)) {
                            continue;
                        }
                        $slots[$t] = $t + $step;
                    }
                }
            }

            $cursor = $cursor->modify('+1 day');
        }

        ksort($slots);

        $result = [];
        foreach ($slots as $start => $end) {
            $result[] = [
                'starts_at' => (new DateTimeImmutable('@'.$start))->setTimezone($this->utc),
                'ends_at' => (new DateTimeImmutable('@'.$end))->setTimezone($this->utc),
            ];
        }

        return $result;
    }

    private function ts(string $date, string $time): int
    {
        return (new DateTimeImmutable($date.' '.$time, $this->tz))->getTimestamp();
    }

    /**
     * @param  list<array{0:int,1:int}>  $intervals
     * @return list<array{0:int,1:int}> مرتب و بدون هم‌پوشانی
     */
    private function mergeIntervals(array $intervals): array
    {
        usort($intervals, fn (array $a, array $b) => $a[0] <=> $b[0]);

        $merged = [];
        foreach ($intervals as [$s, $e]) {
            if ($e <= $s) {
                continue;
            }
            $lastIndex = count($merged) - 1;
            if ($lastIndex >= 0 && $s <= $merged[$lastIndex][1]) {
                $merged[$lastIndex][1] = max($merged[$lastIndex][1], $e);
            } else {
                $merged[] = [$s, $e];
            }
        }

        return $merged;
    }

    /**
     * هم‌پوشانی نیم‌باز: [s, e) با بازه‌های merged. نوبتی که دقیقاً سر اسلات تمام می‌شود مانع نیست.
     * جست‌وجوی دودویی روی بازه‌های مرتب‌شده (O(log n) برای هر اسلات).
     *
     * @param  list<array{0:int,1:int}>  $merged
     */
    private function isBlocked(int $s, int $e, array $merged): bool
    {
        $lo = 0;
        $hi = count($merged);
        while ($lo < $hi) {
            $mid = ($lo + $hi) >> 1;
            if ($merged[$mid][1] > $s) {
                $hi = $mid;
            } else {
                $lo = $mid + 1;
            }
        }

        return $lo < count($merged) && $merged[$lo][0] < $e;
    }
}
