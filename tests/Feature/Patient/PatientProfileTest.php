<?php

use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

const VALID_CODE = '0499370899';
const OTHER_VALID_CODE = '1234567891';

beforeEach(function () {
    $this->makePatient = function (string $phone = '09123456789') {
        $user = User::forceCreate(['name' => '', 'phone' => $phone, 'role' => 'patient']);
        $patient = $user->patient()->create(['first_name' => '', 'last_name' => '', 'phone' => $phone]);

        return [$user, $patient];
    };
});

it('requires authentication', function () {
    $this->patchJson('/api/patient/profile', [])->assertUnauthorized();
});

it('completes the profile and updates the user name', function () {
    [$user, $patient] = ($this->makePatient)();
    Sanctum::actingAs($user);

    $this->patchJson('/api/patient/profile', [
        'first_name' => ' علی ', 'last_name' => 'احمدی',
        'birth_date' => '1990-05-20', 'gender' => 'male',
    ])->assertOk()
        ->assertJsonPath('profile.first_name', 'علی')
        ->assertJsonPath('profile.birth_date', '1990-05-20')
        ->assertJsonPath('profile.profile_completed', true);

    expect($user->fresh()->name)->toBe('علی احمدی');

    $this->getJson('/api/auth/me')->assertJsonPath('user.profile_completed', true);
});

it('stores the national code encrypted and never returns it', function () {
    [$user, $patient] = ($this->makePatient)();
    Sanctum::actingAs($user);

    $response = $this->patchJson('/api/patient/profile', [
        'first_name' => 'علی', 'last_name' => 'احمدی', 'national_code' => '۰۴۹۹۳۷۰۸۹۹',
    ])->assertOk()->assertJsonPath('profile.has_national_code', true);

    expect($response->getContent())->not->toContain(VALID_CODE);

    $row = DB::table('patients')->first();
    expect($row->national_code_encrypted)->not->toContain(VALID_CODE)
        ->and($row->national_code_hash)->toBe(Patient::hashNationalCode(VALID_CODE))
        ->and($patient->fresh()->national_code)->toBe(VALID_CODE);
});

it('rejects an invalid national code', function (string $code) {
    [$user] = ($this->makePatient)();
    Sanctum::actingAs($user);

    $this->patchJson('/api/patient/profile', [
        'first_name' => 'علی', 'last_name' => 'احمدی', 'national_code' => $code,
    ])->assertJsonValidationErrors('national_code');
})->with(['1234567890', '1111111111', '123', 'abcdefghij']);

it('rejects a national code used by another patient', function () {
    [$u1] = ($this->makePatient)('09123456789');
    [$u2] = ($this->makePatient)('09350000000');
    $body = ['first_name' => 'علی', 'last_name' => 'احمدی', 'national_code' => VALID_CODE];

    Sanctum::actingAs($u1);
    $this->patchJson('/api/patient/profile', $body)->assertOk();

    Sanctum::actingAs($u2);
    $this->patchJson('/api/patient/profile', $body)->assertJsonValidationErrors('national_code');

    // خود بیمار می‌تواند دوباره همان کد را ذخیره کند
    Sanctum::actingAs($u1);
    $this->patchJson('/api/patient/profile', $body)->assertOk();
});

it('allows clearing the national code', function () {
    [$user] = ($this->makePatient)();
    Sanctum::actingAs($user);
    $body = ['first_name' => 'علی', 'last_name' => 'احمدی'];

    $this->patchJson('/api/patient/profile', $body + ['national_code' => VALID_CODE])->assertOk();
    $this->patchJson('/api/patient/profile', $body + ['national_code' => null])
        ->assertOk()->assertJsonPath('profile.has_national_code', false);
});

it('keeps the national code when the field is omitted', function () {
    [$user] = ($this->makePatient)();
    Sanctum::actingAs($user);
    $body = ['first_name' => 'علی', 'last_name' => 'احمدی'];

    $this->patchJson('/api/patient/profile', $body + ['national_code' => VALID_CODE])->assertOk();
    $this->patchJson('/api/patient/profile', $body)->assertJsonPath('profile.has_national_code', true);
});

it('validates names, birth date and gender', function () {
    [$user] = ($this->makePatient)();
    Sanctum::actingAs($user);

    $this->patchJson('/api/patient/profile', [
        'birth_date' => '2999-01-01', 'gender' => 'x',
    ])->assertJsonValidationErrors(['first_name', 'last_name', 'birth_date', 'gender']);
});

it('is only for patients', function () {
    Sanctum::actingAs(User::forceCreate(['name' => 'د', 'phone' => '09120000000', 'role' => 'doctor']));

    $this->getJson('/api/patient/profile')->assertForbidden();
    $this->patchJson('/api/patient/profile', ['first_name' => 'a', 'last_name' => 'b'])->assertForbidden();
});
