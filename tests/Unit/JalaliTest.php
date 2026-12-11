<?php

use App\Support\Jalali;

it('converts known dates', function (string $gregorian, string $jalali) {
    expect(Jalali::format(new DateTimeImmutable($gregorian)))->toBe($jalali);
})->with([
    ['2026-03-21', '1405/01/01'],
    ['2026-03-20', '1404/12/29'],
    ['2026-12-09', '1405/09/18'],
    ['2024-03-20', '1403/01/01'],
    ['2025-03-20', '1403/12/30'], // سال کبیسه
    ['2025-03-21', '1404/01/01'],
    ['2026-09-22', '1405/06/31'],
    ['2026-09-23', '1405/07/01'],
]);
