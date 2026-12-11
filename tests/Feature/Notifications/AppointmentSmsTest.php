<?php

use App\Contracts\PatternSms;
use App\Enums\AppointmentStatus;
use App\Jobs\SendAppointmentSms;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\User;
use App\Services\Booking\BookingService;
use App\Support\NotificationSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'services.ippanel.patterns' => ['booked' => 'p-booked', 'cancelled' => 'p-cancel', 'reminder' => 'p-remind'],
        'booking.timezone' => 'Asia/Tehran',
    ]);

    $this->sent = [];
    $sent = &$this->sent;
    $this->app->instance(PatternSms::class, new class($sent) implements PatternSms
    {
        public bool $ok = true;

        public function __construct(private array &$sent) {}

        public function sendPattern(string $mobileE164, string $patternCode, array $params): bool
        {
            $this->sent[] = compact('mobileE164', 'patternCode', 'params');

            return $this->ok;
        }
    });

    $this->doctor = Doctor::create([
        'user_id' => User::forceCreate(['name' => 'دکتر نمونه', 'phone' => '09120000051', 'role' => 'doctor'])->id,
        'specialty' => 'عمومی',
    ]);
    $this->patient = Patient::create(['first_name' => 'علی', 'last_name' => 'احمدی', 'phone' => '09123456789']);

    $this->appointment = fn (string $startsAt, AppointmentStatus $status, ?string $createdAt = null) => tap(Appointment::create([
        'doctor_id' => $this->doctor->id, 'patient_id' => $this->patient->id,
        'starts_at' => $startsAt, 'ends_at' => date('Y-m-d H:i:s', strtotime($startsAt) + 900),
        'status' => $status,
    ]), fn ($a) => $createdAt && Appointment::whereKey($a->id)->update(['created_at' => $createdAt]));
});

it('sends the booked SMS with doctor, Jalali date and clinic-local time', function () {
    // 2026-12-20 10:30 UTC = 14:00 Tehran
    $a = ($this->appointment)('2026-12-20 10:30:00', AppointmentStatus::Pending);
    $a->update(['hold_expires_at' => now()->addMinutes(10)]);

    app(BookingService::class)->confirm($a->id);

    expect($this->sent)->toHaveCount(1);
    expect($this->sent[0])->toMatchArray([
        'mobileE164' => '+989123456789',
        'patternCode' => 'p-booked',
        'params' => ['doctor' => 'دکتر نمونه', 'date' => '1405/09/29', 'time' => '14:00'],
    ]);
});

it('does not repeat the booked SMS when confirm is retried', function () {
    $a = ($this->appointment)('2026-12-20 10:30:00', AppointmentStatus::Pending);
    $a->update(['hold_expires_at' => now()->addMinutes(10)]);

    app(BookingService::class)->confirm($a->id);
    app(BookingService::class)->confirm($a->id);

    expect($this->sent)->toHaveCount(1);
});

it('sends the cancelled SMS only for confirmed appointments', function () {
    $confirmed = ($this->appointment)('2026-12-20 10:30:00', AppointmentStatus::Confirmed);
    $hold = ($this->appointment)('2026-12-21 10:30:00', AppointmentStatus::Pending);
    $hold->update(['hold_expires_at' => now()->addMinutes(10)]);
    $userId = $this->doctor->user_id;

    app(BookingService::class)->cancel($hold->id, $userId);
    expect($this->sent)->toBeEmpty();

    app(BookingService::class)->cancel($confirmed->id, $userId, ignoreDeadline: true);
    expect($this->sent)->toHaveCount(1)->and($this->sent[0]['patternCode'])->toBe('p-cancel');
});

it('skips silently when the pattern is not configured', function () {
    config(['services.ippanel.patterns.booked' => null]);
    $a = ($this->appointment)('2026-12-20 10:30:00', AppointmentStatus::Confirmed);

    dispatch_sync(new SendAppointmentSms($a->id, SendAppointmentSms::BOOKED));

    expect($this->sent)->toBeEmpty();
});

it('does not send when the appointment state changed before the job ran', function () {
    $a = ($this->appointment)('2026-12-20 10:30:00', AppointmentStatus::Cancelled);

    dispatch_sync(new SendAppointmentSms($a->id, SendAppointmentSms::BOOKED));
    dispatch_sync(new SendAppointmentSms($a->id, SendAppointmentSms::REMINDER));

    expect($this->sent)->toBeEmpty();
});

it('fails the job when the provider rejects the message so the queue retries', function () {
    $a = ($this->appointment)('2026-12-20 10:30:00', AppointmentStatus::Confirmed);
    app(PatternSms::class)->ok = false;

    expect(fn () => dispatch_sync(new SendAppointmentSms($a->id, SendAppointmentSms::BOOKED)))
        ->toThrow(RuntimeException::class);
});

describe('reminders', function () {
    beforeEach(function () {
        $this->travelTo('2026-12-20 08:00:00');
        Queue::fake();
    });

    it('queues a reminder inside the default 2 hour window, once', function () {
        $a = ($this->appointment)('2026-12-20 09:30:00', AppointmentStatus::Confirmed, '2026-12-19 08:00:00');
        $tooFar = ($this->appointment)('2026-12-20 12:00:00', AppointmentStatus::Confirmed, '2026-12-19 08:00:00');

        Artisan::call('appointments:send-reminders');
        Artisan::call('appointments:send-reminders');

        Queue::assertPushed(SendAppointmentSms::class, 1);
        Queue::assertPushed(fn (SendAppointmentSms $j) => $j->appointmentId === $a->id && $j->kind === 'reminder');
        expect($a->fresh()->reminder_sent_at)->not->toBeNull()
            ->and($tooFar->fresh()->reminder_sent_at)->toBeNull();
    });

    it('follows the lead time chosen in the admin settings', function () {
        $a = ($this->appointment)('2026-12-21 06:00:00', AppointmentStatus::Confirmed, '2026-12-18 08:00:00');

        Artisan::call('appointments:send-reminders');
        Queue::assertNothingPushed();

        NotificationSettings::save(true, 1440);
        Artisan::call('appointments:send-reminders');

        Queue::assertPushed(fn (SendAppointmentSms $j) => $j->appointmentId === $a->id);
    });

    it('does nothing when reminders are disabled', function () {
        ($this->appointment)('2026-12-20 09:30:00', AppointmentStatus::Confirmed, '2026-12-19 08:00:00');
        NotificationSettings::save(false, 120);

        Artisan::call('appointments:send-reminders');

        Queue::assertNothingPushed();
    });

    it('skips non-confirmed and already started appointments', function () {
        ($this->appointment)('2026-12-20 09:30:00', AppointmentStatus::Cancelled, '2026-12-19 08:00:00');
        ($this->appointment)('2026-12-20 07:30:00', AppointmentStatus::Confirmed, '2026-12-19 08:00:00');

        Artisan::call('appointments:send-reminders');

        Queue::assertNothingPushed();
    });

    it('skips appointments booked inside the reminder window', function () {
        // رزرو یک ساعت قبل از نوبت؛ همان موقع پیامک «ثبت» گرفته
        ($this->appointment)('2026-12-20 09:00:00', AppointmentStatus::Confirmed, '2026-12-20 08:00:00');

        Artisan::call('appointments:send-reminders');

        Queue::assertNothingPushed();
    });
});

it('clamps the stored lead time to a sane range', function () {
    NotificationSettings::save(true, 5);
    expect(NotificationSettings::reminderMinutes())->toBe(30);
    NotificationSettings::save(true, 999999);
    expect(NotificationSettings::reminderMinutes())->toBe(10080);
});
