<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
use App\Services\Booking\SlotGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\BookingFixtures;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'app.timezone' => 'UTC',
        'booking.timezone' => 'Asia/Tehran',
        'booking.min_lead_minutes' => 60,
        'booking.hold_minutes' => 10,
        'booking.max_active_appointments' => 3,
        'booking.cancel_deadline_minutes' => 120,
    ]);

    Carbon::setTestNow(Carbon::parse('2026-12-01 00:00:00', 'UTC'));

    $this->doctor = BookingFixtures::doctor();
    $this->patient = BookingFixtures::patient();
    $this->start = BookingFixtures::startUtc('09:00'); // 2026-12-05 09:00 تهران = 05:30Z
});

afterEach(fn () => Carbon::setTestNow());

function bookingHold(Patient $patient, Doctor $doctor, CarbonImmutable $start, ?string $key = null)
{
    Sanctum::actingAs($patient->user);

    return test()->postJson('/api/appointments/hold', [
        'doctor_id' => $doctor->id,
        'starts_at' => $start->setTimezone('Asia/Tehran')->format('Y-m-d\TH:i:sP'),
    ], ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
}

function bookingAct(Patient $patient, int $id, string $action)
{
    Sanctum::actingAs($patient->user);

    return test()->postJson("/api/appointments/{$id}/{$action}");
}

function bookingAdvance(int $seconds): void
{
    Carbon::setTestNow(Carbon::now()->addSeconds($seconds));
}

// --- hold ---------------------------------------------------------------

it('holds a free slot for ten minutes', function () {
    bookingHold($this->patient, $this->doctor, $this->start)
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.starts_at', '2026-12-05T09:00:00+03:30')
        ->assertJsonPath('data.ends_at', '2026-12-05T09:30:00+03:30')
        ->assertJsonPath('data.hold_expires_at', '2026-12-01T03:40:00+03:30');

    $this->assertDatabaseHas('appointments', [
        'patient_id' => $this->patient->id,
        'starts_at' => '2026-12-05 05:30:00',
        'hold_expires_at' => '2026-12-01 00:10:00',
    ]);
});

it('returns 409 for a taken slot', function () {
    bookingHold($this->patient, $this->doctor, $this->start)->assertCreated();

    bookingHold(BookingFixtures::patient(), $this->doctor, $this->start)
        ->assertConflict()
        ->assertJsonPath('code', 'SLOT_ALREADY_TAKEN');

    expect(Appointment::count())->toBe(1);
});

it('turns a unique index violation into 409 even if the slot check is bypassed', function () {
    // نوبت مستقیم ثبت می‌شود: لاراول instance کنترلر را روی route نگه می‌دارد، پس
    // اگر پیش از mock درخواست HTTP بزنیم، SlotGenerator واقعی در سرویس می‌ماند
    Appointment::create([
        'doctor_id' => $this->doctor->id,
        'patient_id' => $this->patient->id,
        'starts_at' => $this->start,
        'ends_at' => $this->start->addMinutes(30),
        'status' => AppointmentStatus::Confirmed,
    ]);

    // شبیه‌سازی خرابی لایه‌ی اول: generator اسلات پر را آزاد گزارش می‌کند
    $this->mock(SlotGenerator::class)->shouldReceive('generate')->once()->andReturn([[
        'starts_at' => $this->start->toDateTimeImmutable(),
        'ends_at' => $this->start->addMinutes(30)->toDateTimeImmutable(),
    ]]);

    bookingHold(BookingFixtures::patient(), $this->doctor, $this->start)
        ->assertConflict()
        ->assertJsonPath('code', 'SLOT_ALREADY_TAKEN');

    expect(Appointment::count())->toBe(1);
});

it('rejects times that are off the grid or too soon', function () {
    bookingHold($this->patient, $this->doctor, $this->start->addMinutes(10))
        ->assertUnprocessable()->assertJsonPath('code', 'INVALID_SLOT');

    Carbon::setTestNow(Carbon::instance($this->start->subMinutes(59)));

    bookingHold($this->patient, $this->doctor, $this->start)
        ->assertUnprocessable()->assertJsonPath('code', 'SLOT_TOO_SOON');
});

it('rejects an inactive doctor', function () {
    $this->doctor->update(['is_active' => false]);

    bookingHold($this->patient, $this->doctor, $this->start)
        ->assertUnprocessable()->assertJsonPath('code', 'DOCTOR_UNAVAILABLE');
});

it('validates input and requires the Idempotency-Key header', function () {
    Sanctum::actingAs($this->patient->user);

    $this->postJson('/api/appointments/hold', ['starts_at' => '2026-12-05 09:00'])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'VALIDATION_FAILED')
        ->assertJsonValidationErrors(['doctor_id', 'starts_at', 'idempotency_key']);
});

// --- expiry -------------------------------------------------------------

it('frees an expired hold without waiting for cron', function () {
    $first = bookingHold($this->patient, $this->doctor, $this->start)->json('data.id');
    $url = "/api/doctors/{$this->doctor->id}/slots?from=2026-12-05&to=2026-12-05";
    $slot = '2026-12-05T09:00:00+03:30';

    bookingAdvance(9 * 60 + 59);
    expect($this->getJson($url)->json('data.*.starts_at'))->not->toContain($slot);

    bookingAdvance(1); // دقیقاً لحظه‌ی انقضا
    expect($this->getJson($url)->json('data.*.starts_at'))->toContain($slot);

    bookingHold(BookingFixtures::patient(), $this->doctor, $this->start)->assertCreated();

    expect(Appointment::find($first)->status)->toBe(AppointmentStatus::Cancelled);
});

it('releases only expired holds via the command', function () {
    $old = bookingHold($this->patient, $this->doctor, $this->start)->json('data.id');
    bookingAdvance(5 * 60);
    $fresh = bookingHold($this->patient, $this->doctor, $this->start->addHour())->json('data.id');
    bookingAdvance(5 * 60);

    $this->artisan('appointments:release-expired')
        ->expectsOutputToContain('Released 1')
        ->assertSuccessful();

    expect(Appointment::find($old)->status)->toBe(AppointmentStatus::Cancelled)
        ->and(Appointment::find($fresh)->status)->toBe(AppointmentStatus::Pending);
});

// --- confirm ------------------------------------------------------------

it('confirms a live hold, and confirming twice is harmless', function () {
    $id = bookingHold($this->patient, $this->doctor, $this->start)->json('data.id');

    bookingAct($this->patient, $id, 'confirm')
        ->assertOk()
        ->assertJsonPath('data.status', 'confirmed')
        ->assertJsonPath('data.hold_expires_at', null);

    bookingAdvance(3600);
    bookingAct($this->patient, $id, 'confirm')->assertOk()->assertJsonPath('data.status', 'confirmed');
});

it('refuses to confirm an expired hold, before and after release', function () {
    $id = bookingHold($this->patient, $this->doctor, $this->start)->json('data.id');
    bookingAdvance(10 * 60);

    bookingAct($this->patient, $id, 'confirm')->assertConflict()->assertJsonPath('code', 'HOLD_EXPIRED');

    $this->artisan('appointments:release-expired')->assertSuccessful();

    bookingAct($this->patient, $id, 'confirm')->assertConflict()->assertJsonPath('code', 'HOLD_EXPIRED');
});

// --- patient limits -----------------------------------------------------

it('limits a patient to three active appointments', function () {
    $ids = collect(['09:00', '10:00', '11:00'])->map(
        fn (string $t) => bookingHold($this->patient, $this->doctor, BookingFixtures::startUtc($t))
            ->assertCreated()->json('data.id')
    );

    $fourth = BookingFixtures::startUtc('12:00');

    bookingHold($this->patient, $this->doctor, $fourth)
        ->assertUnprocessable()->assertJsonPath('code', 'PATIENT_LIMIT_REACHED');

    bookingAct($this->patient, $ids[0], 'cancel')->assertOk();

    bookingHold($this->patient, $this->doctor, $fourth)->assertCreated();
});

it('rejects overlapping appointments across doctors', function () {
    bookingHold($this->patient, $this->doctor, $this->start)->assertCreated();
    $other = BookingFixtures::doctor();

    bookingHold($this->patient, $other, $this->start)
        ->assertConflict()->assertJsonPath('code', 'PATIENT_OVERLAP');

    // نوبت پشت‌سرهم هم‌پوشانی نیست
    bookingHold($this->patient, $other, $this->start->addMinutes(30))->assertCreated();
});

// --- idempotency --------------------------------------------------------

it('replays the same result for a repeated Idempotency-Key', function () {
    $first = bookingHold($this->patient, $this->doctor, $this->start, 'key-12345678')->assertCreated();

    bookingHold($this->patient, $this->doctor, $this->start, 'key-12345678')
        ->assertCreated()
        ->assertHeader('Idempotent-Replay', 'true')
        ->assertJsonPath('data.id', $first->json('data.id'));

    expect(Appointment::count())->toBe(1);

    bookingHold($this->patient, $this->doctor, $this->start->addHour(), 'key-12345678')
        ->assertUnprocessable()->assertJsonPath('code', 'IDEMPOTENCY_KEY_REUSED');
});

it('scopes the Idempotency-Key to the patient', function () {
    bookingHold($this->patient, $this->doctor, $this->start, 'key-12345678')->assertCreated();

    bookingHold(BookingFixtures::patient(), $this->doctor, $this->start->addHour(), 'key-12345678')
        ->assertCreated()->assertHeaderMissing('Idempotent-Replay');
});

// --- cancel -------------------------------------------------------------

it('allows cancelling a confirmed appointment up to the deadline and frees the slot', function () {
    $id = bookingHold($this->patient, $this->doctor, $this->start)->json('data.id');
    bookingAct($this->patient, $id, 'confirm')->assertOk();

    Carbon::setTestNow(Carbon::instance($this->start->subHours(2))); // دقیقاً روی مرز

    bookingAct($this->patient, $id, 'cancel')->assertOk()->assertJsonPath('data.status', 'cancelled');

    $this->assertDatabaseHas('appointments', ['id' => $id, 'cancelled_by' => $this->patient->user_id]);

    bookingHold(BookingFixtures::patient(), $this->doctor, $this->start)->assertCreated();
});

it('rejects cancellation after the deadline', function () {
    $id = bookingHold($this->patient, $this->doctor, $this->start)->json('data.id');
    bookingAct($this->patient, $id, 'confirm')->assertOk();

    Carbon::setTestNow(Carbon::instance($this->start->subHours(2)->addSecond()));

    bookingAct($this->patient, $id, 'cancel')
        ->assertUnprocessable()->assertJsonPath('code', 'CANCEL_DEADLINE_PASSED');

    expect(Appointment::find($id)->status)->toBe(AppointmentStatus::Confirmed);
});

it('lets a patient drop an unpaid hold even inside the deadline', function () {
    Carbon::setTestNow(Carbon::instance($this->start->subMinutes(90)));
    $id = bookingHold($this->patient, $this->doctor, $this->start)->assertCreated()->json('data.id');

    bookingAct($this->patient, $id, 'cancel')->assertOk();
});

// --- access -------------------------------------------------------------

it('returns 403 for another patient\'s appointment', function () {
    $id = bookingHold($this->patient, $this->doctor, $this->start)->json('data.id');
    $intruder = BookingFixtures::patient();

    bookingAct($intruder, $id, 'confirm')->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');
    bookingAct($intruder, $id, 'cancel')->assertForbidden();

    expect(Appointment::find($id)->status)->toBe(AppointmentStatus::Pending);
});

it('returns 401 JSON without a token, even without an Accept header', function () {
    $this->get('/api/appointments/mine')
        ->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
});

it('lists only my appointments', function () {
    $id = bookingHold($this->patient, $this->doctor, $this->start)->json('data.id');
    bookingHold(BookingFixtures::patient(), $this->doctor, $this->start->addHour())->assertCreated();

    Sanctum::actingAs($this->patient->user);

    $this->getJson('/api/appointments/mine?scope=upcoming')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $id)
        ->assertJsonPath('data.0.doctor.id', $this->doctor->id);

    $this->getJson('/api/appointments/mine?scope=past')->assertOk()->assertJsonCount(0, 'data');
});
