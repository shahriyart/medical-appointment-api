<?php

use App\Models\Doctor;
use App\Models\DoctorSchedule;
use App\Models\User;
use App\Rules\NoOverlappingSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;

uses(RefreshDatabase::class);

beforeEach(function () {
    $user = User::forceCreate(['name' => 'د', 'phone' => '09120000020', 'role' => 'doctor']);
    $this->doctor = Doctor::create(['user_id' => $user->id, 'specialty' => 'عمومی']);
    $this->existing = DoctorSchedule::create([
        'doctor_id' => $this->doctor->id, 'day_of_week' => 0,
        'start_time' => '09:00:00', 'end_time' => '12:00:00', 'slot_minutes' => 15,
    ]);
    $this->passes = fn ($day, $start, $end, $ignore = null) => Validator::make(
        ['end' => $end],
        ['end' => [new NoOverlappingSchedule($this->doctor->id, $day, $start, $ignore)]],
    )->passes();
});

it('rejects overlapping ranges on the same day', function (string $start, string $end) {
    expect(($this->passes)(0, $start, $end))->toBeFalse();
})->with([['08:00', '09:30'], ['11:00', '13:00'], ['09:30', '10:30'], ['08:00', '13:00']]);

it('allows adjacent ranges and other days', function () {
    expect(($this->passes)(0, '12:00', '15:00'))->toBeTrue()
        ->and(($this->passes)(0, '06:00', '09:00'))->toBeTrue()
        ->and(($this->passes)(1, '09:00', '12:00'))->toBeTrue();
});

it('rejects an end time that is not after the start', function () {
    expect(($this->passes)(2, '10:00', '10:00'))->toBeFalse()
        ->and(($this->passes)(2, '10:00', '09:00'))->toBeFalse();
});

it('ignores the record being edited', function () {
    expect(($this->passes)(0, '09:00', '11:00', $this->existing->id))->toBeTrue();
});

it('does not touch another doctor', function () {
    $other = Doctor::create([
        'user_id' => User::forceCreate(['name' => 'د۲', 'phone' => '09120000021', 'role' => 'doctor'])->id,
        'specialty' => 'قلب',
    ]);

    $rule = new NoOverlappingSchedule($other->id, 0, '09:00', null);

    expect(Validator::make(['e' => '12:00'], ['e' => [$rule]])->passes())->toBeTrue();
});
