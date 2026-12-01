<?php

namespace App\Contracts;

interface SmsSender
{
    public function sendOtp(string $mobileE164, string $code): bool;
}
