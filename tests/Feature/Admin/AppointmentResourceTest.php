<?php

use App\Enums\AppointmentStatus;
use App\Filament\Admin\Resources\Appointments\Pages\ListAppointments;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->secretary = User::forceCreate([
        'name' => 'S', 'phone' => '09120000040', 'role' => 'secretary',
        'email' => 's2@example.test', 'password' => 'a-very-long-password',
    ]);
    $this->doctor = Doctor::create([
        'user_id' => User::forceCreate(['name' => 'د', 'phone' => '09120000041', 'role' => 'doctor'])->id,
        'specialty' => 'عمومی',
    ]);
    $this->patient = Patient::create(['first_name' => 'علی', 'last_name' => 'احمدی', 'phone' => '09120000042']);

    $this->book = fn (int $hoursFromNow, AppointmentStatus $status) => Appointment::create([
        'doctor_id' => $this->doctor->id, 'patient_id' => $this->patient->id,
        'starts_at' => now()->addHours($hoursFromNow), 'ends_at' => now()->addHours($hoursFromNow)->addMinutes(15),
        'status' => $status,
    ]);
    $this->actingAs($this->secretary);
});

it('lets a secretary open the list and filter by status', function () {
    $confirmed = ($this->book)(48, AppointmentStatus::Confirmed);
    $cancelled = ($this->book)(72, AppointmentStatus::Cancelled);

    $this->get('/admin/appointments')->assertOk();

    Livewire::test(ListAppointments::class)
        ->assertCanSeeTableRecords([$confirmed, $cancelled])
        ->filterTable('status', 'confirmed')
        ->assertCanSeeTableRecords([$confirmed])
        ->assertCanNotSeeTableRecords([$cancelled]);
});

it('searches by patient phone', function () {
    $a = ($this->book)(48, AppointmentStatus::Confirmed);

    Livewire::test(ListAppointments::class)
        ->searchTable('09120000042')->assertCanSeeTableRecords([$a])
        ->searchTable('09999999999')->assertCanNotSeeTableRecords([$a]);
});

it('closes a past confirmed appointment as completed or no-show', function (string $action, AppointmentStatus $expected) {
    $past = ($this->book)(-5, AppointmentStatus::Confirmed);

    Livewire::test(ListAppointments::class)
        ->callAction(TestAction::make($action)->table($past));

    expect($past->fresh()->status)->toBe($expected);
})->with([['complete', AppointmentStatus::Completed], ['no_show', AppointmentStatus::NoShow]]);

it('does not offer closing for future or non-confirmed appointments', function () {
    $future = ($this->book)(48, AppointmentStatus::Confirmed);
    $pendingPast = ($this->book)(-6, AppointmentStatus::Pending);

    Livewire::test(ListAppointments::class)
        ->assertActionHidden(TestAction::make('complete')->table($future))
        ->assertActionHidden(TestAction::make('complete')->table($pendingPast));
});

it('forbids a doctor', function () {
    $this->actingAs(User::forceCreate([
        'name' => 'x', 'phone' => '09120000043', 'role' => 'doctor', 'email' => 'd@example.test', 'password' => 'a-very-long-password',
    ]))->get('/admin/appointments')->assertForbidden();
});
