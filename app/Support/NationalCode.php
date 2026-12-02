<?php

namespace App\Support;

final class NationalCode
{
    public static function isValid(string $code): bool
    {
        if (! preg_match('/^\d{10}$/D', $code) || preg_match('/^(\d)\1{9}$/D', $code)) {
            return false;
        }

        $sum = 0;
        for ($i = 0; $i < 9; $i++) {
            $sum += (int) $code[$i] * (10 - $i);
        }

        $r = $sum % 11;
        $check = (int) $code[9];

        return $r < 2 ? $check === $r : $check === 11 - $r;
    }
}
