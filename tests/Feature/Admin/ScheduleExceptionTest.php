<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\ScheduleException;
use App\Models\User;
use App\Rules\EndAfterStart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->tz = config('booking.timezone');
    $this->doctor = Doctor::create([
        'user_id' => User::forceCreate(['name' => 'د', 'phone' => '09120000030', 'role' => 'doctor'])->id,
        'specialty' => 'عمومی',
    ]);
    $this->patient = Patient::create(['first_name' => 'ب', 'last_name' => 'ی', 'phone' => '09120000031']);

    $this->bookAt = fn (Carbon $localStart, AppointmentStatus $status = AppointmentStatus::Confirmed) => Appointment::create([
        'doctor_id' => $this->doctor->id, 'patient_id' => $this->patient->id,
        'starts_at' => $localStart->copy()->utc(), 'ends_at' => $localStart->copy()->addMinutes(15)->utc(),
        'status' => $status,
    ]);
    $this->leave = fn (array $attrs) => ScheduleException::create(
        ['doctor_id' => $this->doctor->id, 'type' => 'off'] + $attrs
    );
});

it('validates that the end is after the start', function (string $start, string $end, bool $ok) {
    expect(Validator::make(['e' => $end], ['e' => [new EndAfterStart($start)]])->passes())->toBe($ok);
})->with([['09:00', '12:00', true], ['09:00', '09:00', false], ['10:00', '09:00', false]]);

it('counts active appointments under a full-day leave only', function () {
    $day = now($this->tz)->addDays(3)->startOfDay();
    ($this->bookAt)($day->copy()->setTime(10, 0));
    ($this->bookAt)($day->copy()->setTime(11, 0), AppointmentStatus::Cancelled);   // لغوشده شمرده نمی‌شود
    ($this->bookAt)($day->copy()->addDay()->setTime(10, 0));                       // روز بعد

    $leave = ($this->leave)(['date' => $day->toDateString()]);

    expect($leave->conflictingAppointmentsCount())->toBe(1);
});

it('counts only appointments inside a partial leave', function () {
    $day = now($this->tz)->addDays(3)->startOfDay();
    ($this->bookAt)($day->copy()->setTime(9, 0));
    ($this->bookAt)($day->copy()->setTime(11, 0));

    $leave = ($this->leave)(['date' => $day->toDateString(), 'start_time' => '10:30', 'end_time' => '12:00']);

    expect($leave->conflictingAppointmentsCount())->toBe(1);
});

it('does not count for a custom-hours exception', function () {
    $day = now($this->tz)->addDays(3)->startOfDay();
    ($this->bookAt)($day->copy()->setTime(10, 0));

    $custom = ($this->leave)(['date' => $day->toDateString(), 'type' => 'custom', 'start_time' => '14:00', 'end_time' => '18:00']);

    expect($custom->conflictingAppointmentsCount())->toBe(0);
});

it('does not count another doctor', function () {
    $day = now($this->tz)->addDays(3)->startOfDay();
    ($this->bookAt)($day->copy()->setTime(10, 0));

    $other = Doctor::create([
        'user_id' => User::forceCreate(['name' => 'د۲', 'phone' => '09120000032', 'role' => 'doctor'])->id,
        'specialty' => 'قلب',
    ]);
    $leave = ScheduleException::create(['doctor_id' => $other->id, 'type' => 'off', 'date' => $day->toDateString()]);

    expect($leave->conflictingAppointmentsCount())->toBe(0);
});
