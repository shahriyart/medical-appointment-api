<?php

namespace App\Exceptions;

use DomainException;
use Illuminate\Contracts\Debug\ShouldntReport;
use Throwable;

/** خطاهای قابل‌انتظار دامنه‌ی رزرو؛ لاگ نمی‌شوند و مستقیم به JSON تبدیل می‌شوند. */
class BookingException extends DomainException implements ShouldntReport
{
    public function __construct(
        string $message,
        public readonly string $errorCode,
        public readonly int $status = 422,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function doctorUnavailable(): self
    {
        return new self('این پزشک در حال حاضر نوبت نمی‌پذیرد.', 'DOCTOR_UNAVAILABLE');
    }

    public static function slotTooSoon(): self
    {
        return new self('زمان انتخابی گذشته یا بیش از حد نزدیک است.', 'SLOT_TOO_SOON');
    }

    public static function invalidSlot(): self
    {
        return new self('این زمان جزو نوبت‌های پزشک نیست.', 'INVALID_SLOT');
    }

    public static function patientOverlap(): self
    {
        return new self('شما در همین بازه‌ی زمانی نوبت فعال دیگری دارید.', 'PATIENT_OVERLAP', 409);
    }

    public static function patientLimitReached(int $max): self
    {
        return new self("حداکثر {$max} نوبت فعال هم‌زمان مجاز است.", 'PATIENT_LIMIT_REACHED');
    }

    public static function idempotencyKeyReused(): self
    {
        return new self('این Idempotency-Key قبلاً برای درخواست دیگری استفاده شده است.', 'IDEMPOTENCY_KEY_REUSED');
    }

    public static function holdExpired(): self
    {
        return new self('مهلت رزرو موقت تمام شده است. دوباره نوبت بگیرید.', 'HOLD_EXPIRED', 409);
    }

    public static function invalidState(): self
    {
        return new self('این عملیات در وضعیت فعلی نوبت ممکن نیست.', 'INVALID_STATE', 409);
    }

    public static function cancelDeadlinePassed(int $minutes): self
    {
        return new self("لغو نوبت فقط تا {$minutes} دقیقه قبل از شروع آن ممکن است.", 'CANCEL_DEADLINE_PASSED');
    }

    public static function patientProfileRequired(): self
    {
        return new self('ابتدا اطلاعات بیمار را تکمیل کنید.', 'PATIENT_PROFILE_REQUIRED');
    }
}
