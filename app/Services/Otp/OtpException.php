<?php

namespace App\Services\Otp;

use Illuminate\Http\JsonResponse;
use RuntimeException;

class OtpException extends RuntimeException
{
    private function __construct(
        string $message,
        public readonly int $status,
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message);
    }

    public static function tooManyRequests(int $seconds): self
    {
        return new self('تعداد درخواست زیاد است. کمی بعد دوباره تلاش کنید.', 429, max(1, $seconds));
    }

    public static function deliveryFailed(): self
    {
        return new self('ارسال پیامک ناموفق بود. دوباره تلاش کنید.', 502);
    }

    public static function notAllowed(): self
    {
        return new self('ورود با کد پیامکی برای این حساب مجاز نیست.', 403);
    }

    /** خطای مورد انتظار است و در لاگ ثبت نمی‌شود. */
    public function report(): void {}

    public function render(): JsonResponse
    {
        return response()->json(
            array_filter(['message' => $this->getMessage(), 'retry_after' => $this->retryAfter]),
            $this->status,
            $this->retryAfter ? ['Retry-After' => $this->retryAfter] : [],
        );
    }
}
