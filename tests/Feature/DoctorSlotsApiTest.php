<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

// 2026-12-05 شنبه است (day_of_week = 0).

beforeEach(function () {
    config([
        'app.timezone' => 'UTC',
        'booking.timezone' => 'Asia/Tehran',
        'booking.min_lead_minutes' => 60,
    ]);

    // «الان» = 2026-12-01 00:00 UTC  => خیلی قبل از شنبه‌ی 12-05
    Carbon::setTestNow(Carbon::parse('2026-12-01 00:00:00', 'UTC'));
});

afterEach(fn () => Carbon::setTestNow());

function slotsDoctor(array $schedule = [], bool $active = true): int
{
    $userId = DB::table('users')->insertGetId([
        'name' => 'Dr Test',
        'phone' => '0912'.random_int(1000000, 9999999),
        'role' => 'doctor',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $doctorId = DB::table('doctors')->insertGetId([
        'user_id' => $userId,
        'specialty' => 'general',
        'is_active' => $active,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $schedule = $schedule ?: ['day_of_week' => 0, 'start_time' => '09:00:00', 'end_time' => '11:00:00', 'slot_minutes' => 30];

    DB::table('doctor_schedules')->insert($schedule + [
        'doctor_id' => $doctorId, 'is_active' => true,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return $doctorId;
}

function slotsPatient(): int
{
    return DB::table('patients')->insertGetId([
        'first_name' => 'Ali', 'last_name' => 'Test', 'phone' => '09120000000',
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

function slotsAppointment(int $doctorId, string $startUtc, string $endUtc, string $status = 'confirmed', ?string $holdExpiresUtc = null): void
{
    DB::table('appointments')->insert([
        'doctor_id' => $doctorId,
        'patient_id' => slotsPatient(),
        'starts_at' => $startUtc,
        'ends_at' => $endUtc,
        'status' => $status,
        'hold_expires_at' => $holdExpiresUtc,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

function slotsStarts($response): array
{
    return collect($response->json('data'))->pluck('starts_at')->all();
}

it('returns free slots with Asia/Tehran offsets', function () {
    $id = slotsDoctor();

    $response = $this->getJson("/api/doctors/{$id}/slots?from=2026-12-05&to=2026-12-05")->assertOk();

    expect(slotsStarts($response))->toBe([
        '2026-12-05T09:00:00+03:30', '2026-12-05T09:30:00+03:30',
        '2026-12-05T10:00:00+03:30', '2026-12-05T10:30:00+03:30',
    ]);
    expect($response->json('data.0.date'))->toBe('2026-12-05');
    expect($response->json('data.0.duration_minutes'))->toBe(30);
    expect($response->json('meta.timezone'))->toBe('Asia/Tehran');
});

it('excludes pending and confirmed appointments but frees cancelled ones', function () {
    $id = slotsDoctor();
    // 09:00 تهران = 05:30Z
    slotsAppointment($id, '2026-12-05 05:30:00', '2026-12-05 06:00:00', 'confirmed');
    slotsAppointment($id, '2026-12-05 06:00:00', '2026-12-05 06:30:00', 'cancelled');

    $starts = slotsStarts($this->getJson("/api/doctors/{$id}/slots?from=2026-12-05&to=2026-12-05")->assertOk());

    expect($starts)->not->toContain('2026-12-05T09:00:00+03:30');
    expect($starts)->toContain('2026-12-05T09:30:00+03:30');
});

it('excludes an overlapping appointment that does not start on the slot grid', function () {
    $id = slotsDoctor();
    // 09:10–09:40 تهران = 05:40Z–06:10Z => اسلات‌های 09:00 و 09:30 را می‌بندد
    slotsAppointment($id, '2026-12-05 05:40:00', '2026-12-05 06:10:00', 'confirmed');

    $starts = slotsStarts($this->getJson("/api/doctors/{$id}/slots?from=2026-12-05&to=2026-12-05")->assertOk());

    expect($starts)->toBe(['2026-12-05T10:00:00+03:30', '2026-12-05T10:30:00+03:30']);
});

it('blocks a live hold and ignores an expired hold', function () {
    $id = slotsDoctor();
    // hold فعال روی 09:00 (تا 2026-12-01 00:10Z)، hold منقضی روی 09:30 (تا 2026-11-30 23:00Z)
    slotsAppointment($id, '2026-12-05 05:30:00', '2026-12-05 06:00:00', 'pending', '2026-12-01 00:10:00');
    slotsAppointment($id, '2026-12-05 06:00:00', '2026-12-05 06:30:00', 'pending', '2026-11-30 23:00:00');

    $starts = slotsStarts($this->getJson("/api/doctors/{$id}/slots?from=2026-12-05&to=2026-12-05")->assertOk());

    expect($starts)->not->toContain('2026-12-05T09:00:00+03:30');
    expect($starts)->toContain('2026-12-05T09:30:00+03:30');
});

it('does not treat an old hold_expires_at on a confirmed appointment as expired', function () {
    $id = slotsDoctor();
    slotsAppointment($id, '2026-12-05 05:30:00', '2026-12-05 06:00:00', 'confirmed', '2026-11-30 23:00:00');

    $starts = slotsStarts($this->getJson("/api/doctors/{$id}/slots?from=2026-12-05&to=2026-12-05")->assertOk());

    expect($starts)->not->toContain('2026-12-05T09:00:00+03:30');
});

it('applies a mid-day leave from schedule_exceptions', function () {
    $id = slotsDoctor(['day_of_week' => 0, 'start_time' => '09:00:00', 'end_time' => '13:00:00', 'slot_minutes' => 60]);
    DB::table('schedule_exceptions')->insert([
        'doctor_id' => $id, 'date' => '2026-12-05', 'type' => 'off',
        'start_time' => '10:00:00', 'end_time' => '11:00:00',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $starts = slotsStarts($this->getJson("/api/doctors/{$id}/slots?from=2026-12-05&to=2026-12-05")->assertOk());

    expect($starts)->toBe(['2026-12-05T09:00:00+03:30', '2026-12-05T11:00:00+03:30', '2026-12-05T12:00:00+03:30']);
});

it('hides past slots and slots inside the minimum booking lead', function () {
    $id = slotsDoctor();
    // الان = 2026-12-05 05:45Z (09:15 تهران)، حداقل فاصله ۶۰ دقیقه => اسلات‌ها از 10:15 تهران به بعد
    Carbon::setTestNow(Carbon::parse('2026-12-05 05:45:00', 'UTC'));

    $starts = slotsStarts($this->getJson("/api/doctors/{$id}/slots?from=2026-12-05&to=2026-12-05")->assertOk());

    expect($starts)->toBe(['2026-12-05T10:30:00+03:30']);
});

it('returns 404 for an inactive or unknown doctor', function () {
    $inactive = slotsDoctor([], false);

    $this->getJson("/api/doctors/{$inactive}/slots?from=2026-12-05&to=2026-12-05")->assertNotFound();
    $this->getJson('/api/doctors/999999/slots?from=2026-12-05&to=2026-12-05')->assertNotFound();
});

it('validates the date range', function () {
    $id = slotsDoctor();

    $this->getJson("/api/doctors/{$id}/slots")->assertUnprocessable()->assertJsonValidationErrors(['from', 'to']);
    $this->getJson("/api/doctors/{$id}/slots?from=2026-12-10&to=2026-12-05")->assertUnprocessable();
    $this->getJson("/api/doctors/{$id}/slots?from=2026-12-01&to=2027-01-15")->assertUnprocessable();
    // 31 روز (دو سر شامل) مجاز است
    $this->getJson("/api/doctors/{$id}/slots?from=2026-12-01&to=2026-12-31")->assertOk();
});

it('runs a constant number of queries for a 30-day range (no N+1)', function () {
    $id = slotsDoctor();
    foreach ([0, 2, 4] as $dow) {
        DB::table('doctor_schedules')->insert([
            'doctor_id' => $id, 'day_of_week' => $dow + 1, 'start_time' => '09:00:00', 'end_time' => '17:00:00',
            'slot_minutes' => 15, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
    foreach (range(1, 20) as $i) {
        $start = Carbon::parse('2026-12-05 05:30:00', 'UTC')->addDays($i)->addMinutes(15 * $i);
        slotsAppointment($id, $start->format('Y-m-d H:i:s'), $start->copy()->addMinutes(15)->format('Y-m-d H:i:s'));
    }

    DB::enableQueryLog();
    $response = $this->getJson("/api/doctors/{$id}/slots?from=2026-12-02&to=2026-12-31")->assertOk();
    $queries = collect(DB::getQueryLog())->pluck('query');

    expect($response->json('meta.count'))->toBeGreaterThan(100);
    // 1 بایندینگ دکتر + 3 کوئری سرویس
    expect($queries->count())->toBeLessThanOrEqual(4);
    expect($queries->filter(fn ($q) => str_contains($q, 'from "appointments"') || str_contains($q, 'from `appointments`')))->toHaveCount(1);
});

it('enforces the unique index: no two active appointments in one slot, but a cancelled one frees it', function () {
    $id = slotsDoctor();
    slotsAppointment($id, '2026-12-05 05:30:00', '2026-12-05 06:00:00', 'confirmed');

    expect(fn () => slotsAppointment($id, '2026-12-05 05:30:00', '2026-12-05 06:00:00', 'pending'))
        ->toThrow(Illuminate\Database\QueryException::class);

    DB::table('appointments')->where('doctor_id', $id)->update(['status' => 'cancelled']);

    slotsAppointment($id, '2026-12-05 05:30:00', '2026-12-05 06:00:00', 'pending');
    expect(DB::table('appointments')->where('doctor_id', $id)->count())->toBe(2);
});
