<?php

namespace App\Services\Otp;

use App\Contracts\SmsSender;
use App\Support\PhoneNumber;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

class OtpService
{
    public function __construct(private readonly SmsSender $sms) {}

    public function send(string $phone): void
    {
        $key = $this->key($phone);
        $this->ensureBelowLimit('otp:global', config('otp.max_global_per_hour'));

        // Cache::add اتمیک است: از دو درخواست هم‌زمان فقط یکی رد می‌شود
        $wait = config('otp.resend_seconds');
        if (! Cache::add("otp:cooldown:{$key}", now()->addSeconds($wait)->getTimestamp(), $wait)) {
            throw OtpException::tooManyRequests(
                (int) Cache::get("otp:cooldown:{$key}") - now()->getTimestamp()
            );
        }

        $this->ensureBelowLimit("otp:hour:{$key}", config('otp.max_per_hour'));
        RateLimiter::hit("otp:hour:{$key}", 3600);
        RateLimiter::hit('otp:global', 3600);

        $length = config('otp.length');
        $code = str_pad((string) random_int(0, 10 ** $length - 1), $length, '0', STR_PAD_LEFT);
        $expiresAt = now()->addSeconds(config('otp.ttl_seconds'));

        Cache::put("otp:code:{$key}", [
            'hash' => $this->hash($phone, $code),
            'attempts' => 0,
            'expires_at' => $expiresAt->getTimestamp(),
        ], $expiresAt);

        if (! $this->sms->sendOtp(PhoneNumber::toE164($phone), $code)) {
            Cache::forget("otp:code:{$key}");
            Cache::forget("otp:cooldown:{$key}");

            throw OtpException::deliveryFailed();
        }
    }

    /** کد درست فقط یک بار پذیرفته می‌شود. */
    public function verify(string $phone, string $code): bool
    {
        $key = $this->key($phone);

        try {
            // قفل: تلاش‌های موازی نمی‌توانند شمارنده را دور بزنند
            return Cache::lock("otp:lock:{$key}", 10)->block(3, function () use ($phone, $code, $key): bool {
                $record = Cache::get("otp:code:{$key}");

                if ($record === null) {
                    return false;
                }

                if (hash_equals($record['hash'], $this->hash($phone, $code))) {
                    Cache::forget("otp:code:{$key}");

                    return true;
                }

                if (++$record['attempts'] >= config('otp.max_attempts')) {
                    Cache::forget("otp:code:{$key}");
                } else {
                    Cache::put("otp:code:{$key}", $record, Carbon::createFromTimestamp($record['expires_at']));
                }

                return false;
            });
        } catch (LockTimeoutException) {
            throw OtpException::tooManyRequests(1);
        }
    }

    private function ensureBelowLimit(string $limiterKey, int $max): void
    {
        if (RateLimiter::tooManyAttempts($limiterKey, $max)) {
            throw OtpException::tooManyRequests(RateLimiter::availableIn($limiterKey));
        }
    }

    /** شماره‌ی موبایل به‌صورت خام در کلید cache ذخیره نمی‌شود. */
    private function key(string $phone): string
    {
        return hash_hmac('sha256', $phone, config('app.key'));
    }

    private function hash(string $phone, string $code): string
    {
        return hash_hmac('sha256', "{$phone}|{$code}", config('app.key'));
    }
}
