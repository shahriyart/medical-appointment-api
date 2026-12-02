<?php

use App\Filament\Admin\Resources\Patients\Pages\CreatePatient;
use App\Filament\Admin\Resources\Users\Pages\CreateUser;
use App\Models\Patient;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->admin = User::forceCreate(['name' => 'A', 'phone' => '09120000010', 'role' => 'admin', 'email' => 'a@example.test', 'password' => 'a-very-long-password']);
    $this->secretary = User::forceCreate(['name' => 'S', 'phone' => '09120000011', 'role' => 'secretary', 'email' => 's@example.test', 'password' => 'a-very-long-password']);
});

it('creates a secretary with the role set outside mass assignment', function () {
    $this->actingAs($this->admin);

    Livewire::test(CreateUser::class)
        ->fillForm([
            'name' => 'منشی', 'phone' => '09121111111', 'email' => 'sec@example.test',
            'role' => 'secretary', 'password' => 'a-very-long-password',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $user = User::where('phone', '09121111111')->sole();
    expect($user->role)->toBe('secretary')->and($user->phone_verified_at)->not->toBeNull();
});

it('creates a doctor without a password', function () {
    $this->actingAs($this->admin);

    Livewire::test(CreateUser::class)
        ->fillForm(['name' => 'دکتر', 'phone' => '09122222222', 'role' => 'doctor'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(User::where('phone', '09122222222')->sole()->role)->toBe('doctor');
});

it('requires an email and password for secretaries', function () {
    $this->actingAs($this->admin);

    Livewire::test(CreateUser::class)
        ->fillForm(['name' => 'x', 'phone' => '09123333333', 'role' => 'secretary'])
        ->call('create')
        ->assertHasFormErrors(['email' => 'required', 'password' => 'required']);
});

it('rejects a non-normalized phone', function () {
    $this->actingAs($this->admin);

    Livewire::test(CreateUser::class)
        ->fillForm(['name' => 'x', 'phone' => '0912 333 3333', 'role' => 'doctor'])
        ->call('create')
        ->assertHasFormErrors(['phone']);
});

it('lets a secretary register a patient with an encrypted national code', function () {
    $this->actingAs($this->secretary);

    Livewire::test(CreatePatient::class)
        ->fillForm([
            'first_name' => 'علی', 'last_name' => 'احمدی',
            'phone' => '09124444444', 'national_code' => '0499370899',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $row = DB::table('patients')->sole();
    expect($row->user_id)->toBeNull()
        ->and($row->national_code_encrypted)->not->toContain('0499370899')
        ->and($row->national_code_hash)->toBe(Patient::hashNationalCode('0499370899'));
});

it('rejects an invalid or duplicate national code for patients', function () {
    $this->actingAs($this->secretary);
    Patient::create(['first_name' => 'a', 'last_name' => 'b', 'phone' => '09125555555', 'national_code' => '0499370899']);

    foreach (['1234567890', '0499370899'] as $code) {
        Livewire::test(CreatePatient::class)
            ->fillForm(['first_name' => 'x', 'last_name' => 'y', 'phone' => '09126666666', 'national_code' => $code])
            ->call('create')
            ->assertHasFormErrors(['national_code']);
    }
});
