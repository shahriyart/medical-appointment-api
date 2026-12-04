<?php

use App\Enums\AppointmentStatus;
use App\Filament\Admin\Resources\Appointments\Pages\ListAppointments;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\DoctorSchedule;
use App\Models\Patient;
use App\Models\User;
use App\Services\Booking\SlotGenerator;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->secretary = User::forceCreate([
        'name' => 'S', 'phone' => '09120000050', 'role' => 'secretary',
        'email' => 's3@example.test', 'password' => 'a-very-long-password',
    ]);
    $this->doctor = Doctor::create([
        'user_id' => User::forceCreate(['name' => 'د', 'phone' => '09120000051', 'role' => 'doctor'])->id,
        'specialty' => 'عمومی',
    ]);
    $this->patient = Patient::create(['first_name' => 'علی', 'last_name' => 'احمدی', 'phone' => '09120000052']);

    // 0 = شنبه ... 6 = جمعه
    $this->date = now(config('booking.timezone'))->addDays(3);
    DoctorSchedule::create([
        'doctor_id' => $this->doctor->id, 'day_of_week' => ($this->date->dayOfWeek + 1) % 7,
        'start_time' => '09:00:00', 'end_time' => '12:00:00', 'slot_minutes' => 15,
    ]);
    $this->firstSlot = fn () => app(SlotGenerator::class)
        ->generate($this->doctor->id, $this->date->toDateString(), $this->date->toDateString())[0]['starts_at']
        ->format('Y-m-d\TH:i:sP');
    $this->bookData = fn () => [
        'patient_id' => $this->patient->id, 'doctor_id' => $this->doctor->id,
        'date' => $this->date->toDateString(), 'slot' => ($this->firstSlot)(),
    ];

    $this->actingAs($this->secretary);
});

it('lets a secretary book a free slot as confirmed', function () {
    Livewire::test(ListAppointments::class)
        ->callAction('book', data: ($this->bookData)())
        ->assertHasNoActionErrors();

    $appointment = Appointment::sole();
    expect($appointment->status)->toBe(AppointmentStatus::Confirmed)
        ->and($appointment->patient_id)->toBe($this->patient->id)
        ->and($appointment->doctor_id)->toBe($this->doctor->id);
});

it('does not double book the same slot', function () {
    $other = Patient::create(['first_name' => 'سارا', 'last_name' => 'رضایی', 'phone' => '09120000053']);

    $data = ($this->bookData)();   // یک بار محاسبه می‌شود تا هر دو بار همان ساعت باشد

    Livewire::test(ListAppointments::class)->callAction('book', data: $data);
    Livewire::test(ListAppointments::class)->callAction('book', data: ['patient_id' => $other->id] + $data);

    expect(Appointment::count())->toBe(1);
});

it('requires every field', function () {
    Livewire::test(ListAppointments::class)
        ->callAction('book', data: [])
        ->assertHasActionErrors(['patient_id', 'doctor_id', 'date', 'slot']);

    expect(Appointment::count())->toBe(0);
});

it('lets a secretary cancel a future appointment and records who did it', function () {
    $appointment = Appointment::create([
        'doctor_id' => $this->doctor->id, 'patient_id' => $this->patient->id,
        'starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addMinutes(15),
        'status' => AppointmentStatus::Confirmed,
    ]);

    Livewire::test(ListAppointments::class)
        ->callAction(TestAction::make('cancel')->table($appointment));

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Cancelled)
        ->and($appointment->fresh()->cancelled_by)->toBe($this->secretary->id);
});

it('hides cancel for finished appointments', function () {
    $done = Appointment::create([
        'doctor_id' => $this->doctor->id, 'patient_id' => $this->patient->id,
        'starts_at' => now()->subDays(2), 'ends_at' => now()->subDays(2)->addMinutes(15),
        'status' => AppointmentStatus::Completed,
    ]);

    Livewire::test(ListAppointments::class)
        ->assertActionHidden(TestAction::make('cancel')->table($done));
});

it('lets a secretary cancel inside the patient cancellation deadline', function () {
    $soon = Appointment::create([
        'doctor_id' => $this->doctor->id, 'patient_id' => $this->patient->id,
        'starts_at' => now()->addMinutes(30), 'ends_at' => now()->addMinutes(45),
        'status' => AppointmentStatus::Confirmed,
    ]);

    Livewire::test(ListAppointments::class)
        ->callAction(TestAction::make('cancel')->table($soon));

    expect($soon->fresh()->status)->toBe(AppointmentStatus::Cancelled);
});

it('keeps the deadline for the default (patient) cancellation', function () {
    $soon = Appointment::create([
        'doctor_id' => $this->doctor->id, 'patient_id' => $this->patient->id,
        'starts_at' => now()->addMinutes(30), 'ends_at' => now()->addMinutes(45),
        'status' => AppointmentStatus::Confirmed,
    ]);

    expect(fn () => app(\App\Services\Booking\BookingService::class)->cancel($soon->id, $this->secretary->id))
        ->toThrow(\App\Exceptions\BookingException::class);
    expect($soon->fresh()->status)->toBe(AppointmentStatus::Confirmed);
});