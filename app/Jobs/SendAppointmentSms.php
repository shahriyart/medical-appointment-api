<?php

namespace App\Jobs;

use App\Contracts\PatternSms;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Support\Jalali;
use App\Support\PhoneNumber;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * پیامک نوبت: booked | cancelled | reminder.
 * وضعیت نوبت هنگام اجرا دوباره بررسی می‌شود (بین صف و اجرا ممکن است عوض شده باشد).
 * فقط حداقل داده در پیامک می‌آید: نام پزشک، تاریخ و ساعت.
 */
class SendAppointmentSms implements ShouldQueue
{
    use Queueable;

    public const BOOKED = 'booked';

    public const CANCELLED = 'cancelled';

    public const REMINDER = 'reminder';

    public int $tries = 3;

    public function __construct(public readonly int $appointmentId, public readonly string $kind) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(PatternSms $sms): void
    {
        $appointment = Appointment::query()->with(['doctor.user', 'patient'])->find($this->appointmentId);

        if ($appointment === null || ! $this->stillRelevant($appointment)) {
            return;
        }

        $pattern = config("services.ippanel.patterns.{$this->kind}");

        if (blank($pattern)) {
            Log::info("SMS pattern for '{$this->kind}' is not configured; skipped");

            return;
        }

        $phone = PhoneNumber::normalize((string) $appointment->patient?->phone);

        if ($phone === null) {
            return;
        }

        if (! $sms->sendPattern(PhoneNumber::toE164($phone), $pattern, self::params($appointment))) {
            // شماره و متن در پیام خطا نمی‌آید
            throw new RuntimeException("Appointment SMS '{$this->kind}' failed for appointment {$this->appointmentId}");
        }
    }

    /** @return array{doctor:string,date:string,time:string} */
    public static function params(Appointment $appointment): array
    {
        $local = $appointment->starts_at->setTimezone(config('booking.timezone'));

        return [
            'doctor' => (string) $appointment->doctor?->user?->name,
            'date' => Jalali::format($local),
            'time' => $local->format('H:i'),
        ];
    }

    private function stillRelevant(Appointment $appointment): bool
    {
        return match ($this->kind) {
            self::BOOKED => $appointment->status === AppointmentStatus::Confirmed,
            self::CANCELLED => $appointment->status === AppointmentStatus::Cancelled,
            self::REMINDER => $appointment->status === AppointmentStatus::Confirmed
                && $appointment->starts_at->isFuture(),
            default => false,
        };
    }
}
