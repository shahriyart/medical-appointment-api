<?php

use App\Contracts\SmsSender;
use App\Models\Patient;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

const OTP_PHONE = '09123456789';

beforeEach(function () {
    $this->sms = new class implements SmsSender
    {
        public array $sent = [];

        public bool $succeeds = true;

        public function sendOtp(string $mobileE164, string $code): bool
        {
            $this->sent[] = ['to' => $mobileE164, 'code' => $code];

            return $this->succeeds;
        }
    };

    $this->app->instance(SmsSender::class, $this->sms);

    $this->requestCode = fn () => $this->postJson('/api/auth/otp/send', ['phone' => OTP_PHONE]);
    $this->submit = fn (string $code) => $this->postJson('/api/auth/otp/verify', [
        'phone' => OTP_PHONE, 'code' => $code,
    ]);
    $this->login = function () {
        ($this->requestCode)()->assertOk();

        return ($this->submit)(end($this->sms->sent)['code']);
    };
    $this->wrongCode = fn () => str_pad(
        (string) (((int) end($this->sms->sent)['code'] + 1) % 1_000_000), 6, '0', STR_PAD_LEFT
    );
    $this->makeUser = fn (string $role) => User::forceCreate([
        'name' => 'Test', 'phone' => OTP_PHONE, 'role' => $role,
    ]);
    $this->makeUnlinkedPatient = fn (string $first) => Patient::create([
        'first_name' => $first, 'last_name' => 'احمدی', 'phone' => OTP_PHONE,
    ]);
});

it('normalizes Iranian mobile formats', function (string $input) {
    expect(PhoneNumber::normalize($input))->toBe(OTP_PHONE);
})->with([
    '09123456789', '9123456789', '+989123456789', '00989123456789',
    '989123456789', '0912 345 6789', '۰۹۱۲۳۴۵۶۷۸۹', '٠٩١٢٣٤٥٦٧٨٩',
]);

it('rejects an invalid phone', function () {
    $this->postJson('/api/auth/otp/send', ['phone' => '02112345678'])
        ->assertJsonValidationErrors('phone');

    expect($this->sms->sent)->toBeEmpty();
});

it('sends a six digit code to the E.164 number', function () {
    ($this->requestCode)()->assertOk()->assertJsonPath('expires_in', 120);

    expect($this->sms->sent[0]['to'])->toBe('+989123456789')
        ->and($this->sms->sent[0]['code'])->toMatch('/^\d{6}$/');
});

it('enforces the resend cooldown', function () {
    ($this->requestCode)()->assertOk();
    ($this->requestCode)()->assertStatus(429)->assertHeader('Retry-After');

    $this->travel(61)->seconds();
    ($this->requestCode)()->assertOk();
});

it('limits codes per phone per hour', function () {
    foreach (range(1, 5) as $i) {
        ($this->requestCode)()->assertOk();
        $this->travel(61)->seconds();
    }

    ($this->requestCode)()->assertStatus(429);
    expect($this->sms->sent)->toHaveCount(5);
});

it('allows an immediate retry after a delivery failure', function () {
    $this->sms->succeeds = false;
    ($this->requestCode)()->assertStatus(502);

    $this->sms->succeeds = true;
    ($this->requestCode)()->assertOk();
});

it('creates a user and a patient for a new number', function () {
    $response = ($this->login)()
        ->assertOk()
        ->assertJsonPath('is_new_user', true)
        ->assertJsonPath('user.role', 'patient')
        ->assertJsonPath('user.profile_completed', false);

    $user = User::where('phone', OTP_PHONE)->sole();

    expect($user->phone_verified_at)->not->toBeNull()
        ->and($user->patient->phone)->toBe(OTP_PHONE);

    $this->withToken($response->json('token'))
        ->getJson('/api/auth/me')
        ->assertOk()
        ->assertJsonPath('user.id', $user->id);
});

it('reuses an existing account', function () {
    ($this->makeUser)('patient');

    ($this->login)()->assertOk()->assertJsonPath('is_new_user', false);

    expect(User::count())->toBe(1)->and(Patient::count())->toBe(1);
});

it('accepts a code only once', function () {
    ($this->login)()->assertOk();

    ($this->submit)($this->sms->sent[0]['code'])->assertJsonValidationErrors('code');
});

it('burns the code after five wrong attempts', function () {
    ($this->requestCode)();

    foreach (range(1, 5) as $i) {
        ($this->submit)(($this->wrongCode)())->assertJsonValidationErrors('code');
    }

    ($this->submit)($this->sms->sent[0]['code'])->assertJsonValidationErrors('code');
    expect(User::count())->toBe(0);
});

it('rejects an expired code', function () {
    ($this->requestCode)();
    $this->travel(121)->seconds();

    ($this->submit)($this->sms->sent[0]['code'])->assertJsonValidationErrors('code');
});

it('links the only unlinked patient record', function () {
    $patient = ($this->makeUnlinkedPatient)('علی');

    ($this->login)()->assertOk()->assertJsonPath('user.profile_completed', true);

    expect($patient->fresh()->user_id)->toBe(User::sole()->id)
        ->and(User::sole()->name)->toBe('علی احمدی')
        ->and(Patient::count())->toBe(1);
});

it('does not guess between two unlinked records', function () {
    ($this->makeUnlinkedPatient)('علی');
    ($this->makeUnlinkedPatient)('سارا');

    ($this->login)()->assertOk();

    expect(Patient::whereNull('user_id')->count())->toBe(2)
        ->and(Patient::count())->toBe(3);
});

it('keeps the role of staff and creates no patient', function () {
    ($this->makeUser)('doctor');

    ($this->login)()->assertOk()->assertJsonPath('user.role', 'doctor');

    expect(Patient::count())->toBe(0);
});

it('refuses OTP login for admins', function () {
    ($this->makeUser)('admin');

    ($this->login)()->assertForbidden();

    $this->assertDatabaseCount('personal_access_tokens', 0);
});

it('revokes the token on logout', function () {
    $token = ($this->login)()->json('token');

    $this->withToken($token)->postJson('/api/auth/logout')->assertNoContent();

    $this->assertDatabaseCount('personal_access_tokens', 0);
});
