<?php

namespace App\Services\Booking;

use App\Enums\AppointmentStatus;
use App\Exceptions\BookingException;
use App\Exceptions\SlotAlreadyTakenException;
use App\Jobs\SendAppointmentSms;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * تنها مسیر نوشتن روی جدول appointments.
 *
 * قواعد هم‌زمانی (هر تغییری در این کلاس باید آن‌ها را حفظ کند):
 *  1. ترتیب قفل همیشه: doctor  ->  patient  ->  appointment
 *  2. داخل تراکنش، پیش از گرفتن قفل‌ها هیچ SELECT معمولی اجرا نشود. در REPEATABLE READ
 *     (پیش‌فرض MySQL) اولین SELECT معمولی snapshot تراکنش را می‌سازد؛ اگر قبل از قفل باشد
 *     نوبت‌هایی که تراکنش قبلی commit کرده دیده نمی‌شوند.
 *  3. «الان» بعد از گرفتن قفل خوانده می‌شود تا زمان انتظار پشت قفل هم حساب شود.
 */
class BookingService
{
    private const SLOT_INDEX = 'uq_appointments_no_double_booking';

    /** در صورت deadlock یا lock wait timeout کل تراکنش دوباره اجرا می‌شود. */
    private const ATTEMPTS = 3;

    public function __construct(private readonly SlotGenerator $slots) {}

    /**
     * رزرو موقت. اگر نتیجه تکرار یک Idempotency-Key باشد، wasRecentlyCreated برابر false است.
     *
     * @throws BookingException
     */
    public function hold(int $doctorId, int $patientId, DateTimeInterface $startUtc, ?string $idempotencyKey = null): Appointment
    {
        $start = CarbonImmutable::instance($startUtc)->utc();

        try {
            return DB::transaction(function () use ($doctorId, $patientId, $start, $idempotencyKey) {
                $doctor = $this->lockParticipants($doctorId, $patientId);

                // قبل از هر قانون دیگر: تکرار درخواست موفق باید همان نتیجه را بدهد
                if ($idempotencyKey !== null) {
                    $existing = Appointment::query()
                        ->where('patient_id', $patientId)
                        ->where('idempotency_key', $idempotencyKey)
                        ->first();

                    if ($existing !== null) {
                        return $this->replay($existing, $doctorId, $start);
                    }
                }

                if (! $doctor->is_active) {
                    throw BookingException::doctorUnavailable();
                }

                $now = $this->now();

                if ($start->lt($now->addMinutes((int) config('booking.min_lead_minutes')))) {
                    throw BookingException::slotTooSoon();
                }

                $slot = $this->findFreeSlot($doctorId, $start);

                $this->assertPatientCanBook($patientId, $slot, $now);

                // hold منقضی همین اسلات هنوز pending است و یونیک ایندکس را اشغال کرده
                $this->releaseHolds($doctorId, $now, $start);

                return Appointment::create([
                    'doctor_id' => $doctorId,
                    'patient_id' => $patientId,
                    'starts_at' => $start,
                    'ends_at' => CarbonImmutable::instance($slot['ends_at'])->utc(),
                    'status' => AppointmentStatus::Pending,
                    'hold_expires_at' => $now->addMinutes((int) config('booking.hold_minutes', 10)),
                    'idempotency_key' => $idempotencyKey,
                ]);
            }, self::ATTEMPTS);
        } catch (UniqueConstraintViolationException $e) {
            // لایه‌ی دوم: فقط نقض ایندکس اسلات؛ بقیه‌ی خطاهای یکتایی پنهان نشوند
            if ($this->isSlotConflict($e)) {
                throw new SlotAlreadyTakenException($e);
            }

            throw $e;
        }
    }

    /**
     * تبدیل hold به confirmed. تکرار آن روی نوبت تأییدشده بی‌اثر است.
     *
     * @throws BookingException
     */
    public function confirm(int $appointmentId): Appointment
    {
        return $this->withLockedAppointment($appointmentId, function (Appointment $appointment, CarbonImmutable $now) {
            if ($appointment->status === AppointmentStatus::Confirmed) {
                return null;
            }

            // شامل holdی که command آن را cancelled کرده است
            $releasable = in_array($appointment->status, [AppointmentStatus::Pending, AppointmentStatus::Cancelled], true);

            if ($releasable && $appointment->hold_expires_at !== null && $appointment->hold_expires_at->lte($now)) {
                throw BookingException::holdExpired();
            }

            if ($appointment->status !== AppointmentStatus::Pending || $appointment->starts_at->lte($now)) {
                throw BookingException::invalidState();
            }

            $appointment->update([
                'status' => AppointmentStatus::Confirmed,
                'hold_expires_at' => null,
            ]);

            return SendAppointmentSms::BOOKED;
        });
    }

    /**
     * لغو توسط کاربر. مهلت لغو برای hold موقت اعمال نمی‌شود (رها کردن رزرو پرداخت‌نشده).
     *
     * @throws BookingException
     */
    public function cancel(int $appointmentId, int $cancelledByUserId, bool $ignoreDeadline = false): Appointment
    {
        return $this->withLockedAppointment($appointmentId, function (Appointment $appointment, CarbonImmutable $now) use ($cancelledByUserId, $ignoreDeadline) {
            if ($appointment->status === AppointmentStatus::Cancelled) {
                return null;
            }

            if (! in_array($appointment->status, [AppointmentStatus::Pending, AppointmentStatus::Confirmed], true)) {
                throw BookingException::invalidState();
            }

            $isHold = $appointment->status === AppointmentStatus::Pending && $appointment->hold_expires_at !== null;
            $deadline = (int) config('booking.cancel_deadline_minutes', 120);

            if (! $isHold && ! $ignoreDeadline && $now->gt($appointment->starts_at->subMinutes($deadline))) {
            throw BookingException::cancelDeadlinePassed($deadline);
            }

            // لغو hold پرداخت‌نشده پیامک ندارد؛ فقط نوبت تأییدشده
            $wasConfirmed = $appointment->status === AppointmentStatus::Confirmed;

            $appointment->update([
                'status' => AppointmentStatus::Cancelled,
                'cancelled_at' => $now,
                'cancelled_by' => $cancelledByUserId,
                'hold_expires_at' => null,
            ]);

            return $wasConfirmed ? SendAppointmentSms::CANCELLED : null;
        });
    }

    /** همه‌ی holdهای منقضی را cancelled می‌کند (هر پزشک در تراکنش و قفل خودش). */
    public function releaseExpired(): int
    {
        $doctorIds = Appointment::query()->expiredHold($this->now())->distinct()->pluck('doctor_id');

        $released = 0;

        foreach ($doctorIds as $doctorId) {
            $released += DB::transaction(function () use ($doctorId) {
                Doctor::query()->whereKey($doctorId)->lockForUpdate()->firstOrFail();

                return $this->releaseHolds((int) $doctorId, $this->now());
            }, self::ATTEMPTS);
        }

        return $released;
    }

    /** قفل پزشک جلوی دابل‌بوکینگ را می‌گیرد؛ قفل بیمار جلوی دور زدن سقف و هم‌پوشانی بین پزشک‌ها را. */
    private function lockParticipants(int $doctorId, int $patientId): Doctor
    {
        $doctor = Doctor::query()->whereKey($doctorId)->lockForUpdate()->firstOrFail();
        Patient::query()->whereKey($patientId)->lockForUpdate()->firstOrFail();

        return $doctor;
    }

    /** @param Closure(Appointment, CarbonImmutable): ?string $callback */
    private function withLockedAppointment(int $appointmentId, Closure $callback): Appointment
    {
        // بیرون از تراکنش؛ doctor_id و patient_id یک نوبت تغییر نمی‌کنند
        $ref = Appointment::query()->findOrFail($appointmentId, ['id', 'doctor_id', 'patient_id']);

        $event = null;

        $appointment = DB::transaction(function () use ($ref, $callback, &$event) {
            $this->lockParticipants($ref->doctor_id, $ref->patient_id);

            $appointment = Appointment::query()->whereKey($ref->id)->lockForUpdate()->firstOrFail();

            // callback نام رویداد پیامک (یا null) را برمی‌گرداند
            $event = $callback($appointment, $this->now());

            return $appointment;
        }, self::ATTEMPTS);

        // بعد از commit: job هرگز وضعیتی را نمی‌بیند که ممکن است rollback شود
        if ($event !== null) {
            SendAppointmentSms::dispatch($appointment->id, $event);
        }

        return $appointment;
    }

    /**
     * @return array{starts_at:\DateTimeImmutable, ends_at:\DateTimeImmutable}
     */
    private function findFreeSlot(int $doctorId, CarbonImmutable $start): array
    {
        $date = $start->setTimezone(config('booking.timezone'))->toDateString();

        $match = fn (array $slots): ?array => collect($slots)
            ->first(fn (array $s) => $s['starts_at']->getTimestamp() === $start->getTimestamp());

        $slot = $match($this->slots->generate($doctorId, $date, $date));

        if ($slot !== null) {
            return $slot;
        }

        // فقط در مسیر خطا: «پر شده» (409) را از «چنین اسلاتی وجود ندارد» (422) جدا می‌کند
        if ($match($this->slots->generate($doctorId, $date, $date, ignoreAppointments: true)) !== null) {
            throw new SlotAlreadyTakenException;
        }

        throw BookingException::invalidSlot();
    }

    private function assertPatientCanBook(int $patientId, array $slot, CarbonImmutable $now): void
    {
        $active = Appointment::query()->where('patient_id', $patientId)->active($now);

        $overlaps = (clone $active)
            ->where('starts_at', '<', $slot['ends_at'])
            ->where('ends_at', '>', $slot['starts_at'])
            ->exists();

        if ($overlaps) {
            throw BookingException::patientOverlap();
        }

        $max = (int) config('booking.max_active_appointments', 3);

        if ($active->count() >= $max) {
            throw BookingException::patientLimitReached($max);
        }
    }

    /** فقط زیر قفل پزشک صدا زده شود. */
    private function releaseHolds(int $doctorId, CarbonImmutable $now, ?CarbonImmutable $startsAt = null): int
    {
        $ids = Appointment::query()
            ->where('doctor_id', $doctorId)
            ->when($startsAt, fn ($q) => $q->where('starts_at', $startsAt))
            ->expiredHold($now)
            ->pluck('id');

        if ($ids->isEmpty()) {
            return 0;
        }

        // آپدیت با primary key تا gap lock روی ایندکس‌ها گرفته نشود.
        // hold_expires_at نگه داشته می‌شود تا confirm بعدی خطای HOLD_EXPIRED بدهد.
        return Appointment::query()
            ->whereKey($ids)
            ->where('status', AppointmentStatus::Pending->value)
            ->update([
                'status' => AppointmentStatus::Cancelled->value,
                'cancelled_at' => $now,
            ]);
    }

    private function replay(Appointment $existing, int $doctorId, CarbonImmutable $start): Appointment
    {
        if ($existing->doctor_id != $doctorId || $existing->starts_at->getTimestamp() !== $start->getTimestamp()) {
            throw BookingException::idempotencyKeyReused();
        }

        return $existing;
    }

    private function isSlotConflict(UniqueConstraintViolationException $e): bool
    {
        // پیام خود درایور (بدون متن SQL). MySQL/MariaDB نام ایندکس و SQLite نام ستون‌ها را می‌دهد
        $message = $e->getPrevious()?->getMessage() ?? $e->getMessage();

        return str_contains($message, self::SLOT_INDEX)
            || str_contains($message, 'appointments.active_slot');
    }

    private function now(): CarbonImmutable
    {
        return CarbonImmutable::now('UTC')->startOfSecond();
    }
}
