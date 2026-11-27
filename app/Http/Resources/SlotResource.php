<?php

namespace App\Http\Resources;

use DateTimeZone;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * هر عنصر: ['starts_at' => DateTimeImmutable(UTC), 'ends_at' => DateTimeImmutable(UTC)]
 * خروجی به وقت کلینیک (Asia/Tehran) و ISO-8601 با offset است؛ تبدیل به تقویم شمسی با کلاینت.
 */
class SlotResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $tz = new DateTimeZone(config('booking.timezone'));
        $start = $this->resource['starts_at']->setTimezone($tz);
        $end = $this->resource['ends_at']->setTimezone($tz);

        return [
            'date' => $start->format('Y-m-d'),       // روز میلادی به وقت کلینیک (برای گروه‌بندی در کلاینت)
            'starts_at' => $start->format('c'),      // 2026-12-05T09:00:00+03:30
            'ends_at' => $end->format('c'),
            'duration_minutes' => intdiv($end->getTimestamp() - $start->getTimestamp(), 60),
        ];
    }
}
