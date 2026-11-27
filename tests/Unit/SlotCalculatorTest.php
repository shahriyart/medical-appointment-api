<?php

use App\Services\Booking\SlotCalculator;

// 0 = شنبه ... 6 = جمعه
// 2026-12-05 شنبه است.

function slotCalc(string $tz = 'Asia/Tehran'): SlotCalculator
{
    return new SlotCalculator($tz, 15);
}

function slotRow(int $dow, string $start, string $end, int $minutes): array
{
    return ['day_of_week' => $dow, 'start_time' => $start, 'end_time' => $end, 'slot_minutes' => $minutes];
}

function slotTs(string $local, string $tz = 'Asia/Tehran'): int
{
    return (new DateTimeImmutable($local, new DateTimeZone($tz)))->getTimestamp();
}

/** @return list<string> ساعت‌های شروع به وقت منطقه‌ی داده‌شده */
function slotStarts(array $slots, string $tz = 'Asia/Tehran', string $format = 'H:i'): array
{
    return array_map(
        fn (array $s) => $s['starts_at']->setTimezone(new DateTimeZone($tz))->format($format),
        $slots,
    );
}

/** @return list<string> */
function slotStartsUtc(array $slots): array
{
    return slotStarts($slots, 'UTC', 'Y-m-d\TH:i:s\Z');
}

it('generates every slot in the weekly window', function () {
    $slots = slotCalc()->compute([slotRow(0, '09:00:00', '12:00:00', 15)], [], [], '2026-12-05', '2026-12-05', 0);

    expect($slots)->toHaveCount(12);
    expect(slotStarts($slots)[0])->toBe('09:00');
    expect(slotStarts($slots)[11])->toBe('11:45');
});

it('stores in UTC: 09:00 Tehran is 05:30Z', function () {
    $slots = slotCalc()->compute([slotRow(0, '09:00:00', '10:00:00', 30)], [], [], '2026-12-05', '2026-12-05', 0);

    expect(slotStartsUtc($slots))->toBe(['2026-12-05T05:30:00Z', '2026-12-05T06:00:00Z']);
    expect($slots[0]['starts_at']->getTimezone()->getName())->toBe('UTC');
});

it('maps day_of_week with Saturday as 0 and Friday as 6', function () {
    $weekly = [slotRow(0, '09:00:00', '10:00:00', 30)];

    // 2026-12-05 شنبه، 06 یکشنبه، 11 جمعه
    expect(slotCalc()->compute($weekly, [], [], '2026-12-05', '2026-12-05', 0))->toHaveCount(2);
    expect(slotCalc()->compute($weekly, [], [], '2026-12-06', '2026-12-06', 0))->toBeEmpty();
    expect(slotCalc()->compute($weekly, [], [], '2026-12-11', '2026-12-11', 0))->toBeEmpty();

    $friday = [slotRow(6, '09:00:00', '10:00:00', 30)];
    expect(slotCalc()->compute($friday, [], [], '2026-12-11', '2026-12-11', 0))->toHaveCount(2);
});

it('drops a trailing partial slot at the end of the day (last slot)', function () {
    // 09:00–10:00 با اسلات ۲۰ دقیقه‌ای: دقیقاً ۳ اسلات و آخری 10:00 تمام می‌شود
    $exact = slotCalc()->compute([slotRow(0, '09:00:00', '10:00:00', 20)], [], [], '2026-12-05', '2026-12-05', 0);
    expect(slotStarts($exact))->toBe(['09:00', '09:20', '09:40']);
    expect($exact[2]['ends_at']->setTimezone(new DateTimeZone('Asia/Tehran'))->format('H:i'))->toBe('10:00');

    // 10 دقیقه‌ی اضافه جا برای اسلات چهارم نیست
    $extra = slotCalc()->compute([slotRow(0, '09:00:00', '10:10:00', 20)], [], [], '2026-12-05', '2026-12-05', 0);
    expect(slotStarts($extra))->toBe(['09:00', '09:20', '09:40']);

    // بازه‌ی کوتاه‌تر از یک اسلات => هیچ
    $short = slotCalc()->compute([slotRow(0, '09:00:00', '09:10:00', 15)], [], [], '2026-12-05', '2026-12-05', 0);
    expect($short)->toBeEmpty();
});

it('removes slots covered by a mid-day leave', function () {
    $weekly = [slotRow(0, '09:00:00', '13:00:00', 30)];
    $leave = [['date' => '2026-12-05', 'type' => 'off', 'start_time' => '10:00:00', 'end_time' => '11:00:00']];

    $slots = slotCalc()->compute($weekly, $leave, [], '2026-12-05', '2026-12-05', 0);

    expect(slotStarts($slots))->toBe(['09:00', '09:30', '11:00', '11:30', '12:00', '12:30']);
});

it('removes slots that only partially overlap a mid-day leave', function () {
    $weekly = [slotRow(0, '09:00:00', '12:00:00', 30)];
    $leave = [['date' => '2026-12-05', 'type' => 'off', 'start_time' => '10:15:00', 'end_time' => '10:45:00']];

    $slots = slotCalc()->compute($weekly, $leave, [], '2026-12-05', '2026-12-05', 0);

    // 10:00–10:30 و 10:30–11:00 هر دو با 10:15–10:45 هم‌پوشان‌اند
    expect(slotStarts($slots))->toBe(['09:00', '09:30', '11:00', '11:30']);
});

it('removes the whole day for an off exception without hours', function () {
    $weekly = [slotRow(0, '09:00:00', '12:00:00', 30)];
    $off = [['date' => '2026-12-05', 'type' => 'off', 'start_time' => null, 'end_time' => null]];

    expect(slotCalc()->compute($weekly, $off, [], '2026-12-05', '2026-12-05', 0))->toBeEmpty();

    // هفته‌ی بعد (12-12) تحت تأثیر نیست
    expect(slotCalc()->compute($weekly, $off, [], '2026-12-12', '2026-12-12', 0))->toHaveCount(6);
});

it('replaces the weekly hours with a custom exception and keeps the weekly slot length', function () {
    $weekly = [slotRow(0, '09:00:00', '12:00:00', 30)];
    $custom = [['date' => '2026-12-05', 'type' => 'custom', 'start_time' => '14:00:00', 'end_time' => '15:00:00']];

    $slots = slotCalc()->compute($weekly, $custom, [], '2026-12-05', '2026-12-05', 0);

    expect(slotStarts($slots))->toBe(['14:00', '14:30']);
});

it('uses the default slot length for a custom exception on a day without weekly schedule', function () {
    $custom = [['date' => '2026-12-06', 'type' => 'custom', 'start_time' => '10:00:00', 'end_time' => '11:00:00']];

    $slots = slotCalc()->compute([], $custom, [], '2026-12-06', '2026-12-06', 0);

    expect(slotStarts($slots))->toBe(['10:00', '10:15', '10:30', '10:45']);
});

it('removes every slot that overlaps an existing appointment, but not touching ones', function () {
    $weekly = [slotRow(0, '09:00:00', '11:00:00', 30)];
    $busy = [[slotTs('2026-12-05 09:10'), slotTs('2026-12-05 09:40')]];

    $slots = slotCalc()->compute($weekly, [], $busy, '2026-12-05', '2026-12-05', 0);

    // 09:00 و 09:30 با نوبت 09:10–09:40 هم‌پوشان‌اند؛ 10:00 به بعد آزاد
    expect(slotStarts($slots))->toBe(['10:00', '10:30']);

    // نوبتی که دقیقاً سر 10:00 تمام می‌شود، اسلات 10:00 را نمی‌بندد
    $touching = [[slotTs('2026-12-05 09:00'), slotTs('2026-12-05 10:00')]];
    $slots = slotCalc()->compute($weekly, [], $touching, '2026-12-05', '2026-12-05', 0);
    expect(slotStarts($slots))->toBe(['10:00', '10:30']);
});

it('handles an appointment longer than the slot length and one that spans several slots', function () {
    $weekly = [slotRow(0, '09:00:00', '12:00:00', 15)];
    $busy = [[slotTs('2026-12-05 09:30'), slotTs('2026-12-05 10:30')]];

    $slots = slotCalc()->compute($weekly, [], $busy, '2026-12-05', '2026-12-05', 0);

    expect(slotStarts($slots)[0])->toBe('09:00');
    expect(slotStarts($slots))->not->toContain('09:30', '10:00', '10:15');
    expect(slotStarts($slots)[2])->toBe('10:30');
});

it('drops slots before the earliest allowed start and keeps the boundary one', function () {
    $weekly = [slotRow(0, '09:00:00', '11:00:00', 30)];

    $slots = slotCalc()->compute($weekly, [], [], '2026-12-05', '2026-12-05', slotTs('2026-12-05 10:00'));

    expect(slotStarts($slots))->toBe(['10:00', '10:30']);
});

it('merges several schedule rows of one day in chronological order', function () {
    $weekly = [
        slotRow(0, '16:00:00', '17:00:00', 30),
        slotRow(0, '09:00:00', '10:00:00', 30),
    ];

    $slots = slotCalc()->compute($weekly, [], [], '2026-12-05', '2026-12-05', 0);

    expect(slotStarts($slots))->toBe(['09:00', '09:30', '16:00', '16:30']);
});

it('spans a multi-day range', function () {
    $weekly = [slotRow(0, '09:00:00', '09:30:00', 30)];

    // شنبه‌ها: 12-05 و 12-12 و 12-19
    $slots = slotCalc()->compute($weekly, [], [], '2026-12-05', '2026-12-20', 0);

    expect(slotStarts($slots, 'Asia/Tehran', 'Y-m-d H:i'))->toBe(['2026-12-05 09:00', '2026-12-12 09:00', '2026-12-19 09:00']);
});

it('keeps slot length constant across the spring-forward DST gap', function () {
    // Europe/Berlin — یکشنبه 2026-03-29: ساعت ۰۲:۰۰ به ۰۳:۰۰ می‌پرد
    // بازه‌ی 01:00–04:00 ساعت دیواری فقط ۲ ساعت واقعی است
    $weekly = [slotRow(1, '01:00:00', '04:00:00', 60)];

    $slots = slotCalc('Europe/Berlin')->compute($weekly, [], [], '2026-03-29', '2026-03-29', 0);

    expect(slotStartsUtc($slots))->toBe(['2026-03-29T00:00:00Z', '2026-03-29T01:00:00Z']);
});

it('keeps slot length constant across the fall-back DST overlap', function () {
    // Europe/Berlin — یکشنبه 2026-10-25: ساعت ۰۳:۰۰ به ۰۲:۰۰ برمی‌گردد
    // بازه‌ی 01:00–04:00 ساعت دیواری ۴ ساعت واقعی است
    $weekly = [slotRow(1, '01:00:00', '04:00:00', 60)];

    $slots = slotCalc('Europe/Berlin')->compute($weekly, [], [], '2026-10-25', '2026-10-25', 0);

    expect(slotStartsUtc($slots))->toBe([
        '2026-10-24T23:00:00Z', '2026-10-25T00:00:00Z', '2026-10-25T01:00:00Z', '2026-10-25T02:00:00Z',
    ]);
});

it('converts wall-clock hours with the offset valid on that date (Tehran had DST until 2022)', function () {
    $weekly = [slotRow(3, '09:00:00', '09:30:00', 30)]; // سه‌شنبه

    // 2021-06-01: تهران UTC+04:30 (ساعت تابستانی) — تا ۱۴۰۱ اعمال می‌شد
    $summer2021 = slotCalc()->compute($weekly, [], [], '2021-06-01', '2021-06-01', 0);
    expect(slotStartsUtc($summer2021))->toBe(['2021-06-01T04:30:00Z']);

    // 2026-06-02: تهران ثابت UTC+03:30
    $summer2026 = slotCalc()->compute($weekly, [], [], '2026-06-02', '2026-06-02', 0);
    expect(slotStartsUtc($summer2026))->toBe(['2026-06-02T05:30:00Z']);
});
