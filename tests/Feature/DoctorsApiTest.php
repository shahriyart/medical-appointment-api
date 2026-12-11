<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function listedDoctor(string $name, string $specialty = 'general', bool $active = true, array $extra = []): int
{
    $userId = DB::table('users')->insertGetId([
        'name' => $name,
        'phone' => '0912'.random_int(1000000, 9999999),
        'role' => 'doctor',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return DB::table('doctors')->insertGetId($extra + [
        'user_id' => $userId,
        'specialty' => $specialty,
        'is_active' => $active,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

test('lists only active doctors ordered by name, without sensitive fields', function () {
    $b = listedDoctor('بهرامی', extra: ['medical_license_no' => '12345', 'bio' => 'x', 'consultation_fee' => 500000]);
    $a = listedDoctor('آقایی');
    listedDoctor('غیرفعال', active: false);

    $response = $this->getJson('/api/doctors')->assertOk();

    expect(collect($response->json('data'))->pluck('id')->all())->toBe([$a, $b]);
    expect($response->json('data.1'))->toBe([
        'id' => $b,
        'name' => 'بهرامی',
        'specialty' => 'general',
        'clinic_name' => null,
        'clinic_address' => null,
        'consultation_fee' => 500000,
        'photo_url' => null,
    ]);
    expect($response->json('meta.total'))->toBe(2);
    expect($response->getContent())->not->toContain('12345');
});

test('filters by specialty', function () {
    listedDoctor('الف', 'cardiology');
    $dentist = listedDoctor('ب', 'dentist');

    $ids = collect($this->getJson('/api/doctors?specialty=dentist')->assertOk()->json('data'))->pluck('id')->all();

    expect($ids)->toBe([$dentist]);
});

test('searches by name and treats LIKE wildcards literally', function () {
    $ali = listedDoctor('دکتر علی رضایی');
    listedDoctor('دکتر مریم احمدی');

    $ids = fn (string $q) => collect($this->getJson('/api/doctors?q='.urlencode($q))->assertOk()->json('data'))->pluck('id')->all();

    expect($ids('رضایی'))->toBe([$ali]);
    expect($ids('%%'))->toBe([]);
    expect($ids('__'))->toBe([]);
});

test('arabic letters in the search match persian names', function () {
    $id = listedDoctor('کیانی');

    $found = $this->getJson('/api/doctors?q='.urlencode('كيانی'))->assertOk()->json('data');

    expect(collect($found)->pluck('id')->all())->toBe([$id]);
});

test('paginates and validates query parameters', function () {
    foreach (range(1, 3) as $i) {
        listedDoctor("پزشک $i");
    }

    $page = $this->getJson('/api/doctors?per_page=2')->assertOk();
    expect($page->json('data'))->toHaveCount(2);
    expect($page->json('meta.last_page'))->toBe(2);

    $this->getJson('/api/doctors?per_page=51')->assertStatus(422)->assertJsonValidationErrors('per_page');
    $this->getJson('/api/doctors?q=a')->assertStatus(422)->assertJsonValidationErrors('q');
    $this->getJson('/api/doctors?q=')->assertOk();
});

test('shows one doctor with bio and hides inactive or unknown ones', function () {
    $id = listedDoctor('دکتر نمونه', extra: ['bio' => 'متخصص قلب', 'clinic_name' => 'کلینیک آزمون']);
    $inactive = listedDoctor('غیرفعال', active: false);

    $this->getJson("/api/doctors/$id")
        ->assertOk()
        ->assertJsonPath('data.bio', 'متخصص قلب')
        ->assertJsonPath('data.clinic_name', 'کلینیک آزمون')
        ->assertJsonMissingPath('data.medical_license_no');

    $this->getJson("/api/doctors/$inactive")->assertNotFound()->assertJsonPath('code', 'NOT_FOUND');
    $this->getJson('/api/doctors/999999')->assertNotFound();
});

test('lists distinct specialties of active doctors', function () {
    listedDoctor('الف', 'dentist');
    listedDoctor('ب', 'dentist');
    listedDoctor('پ', 'cardiology');
    listedDoctor('ت', 'hidden', active: false);

    $this->getJson('/api/doctors/specialties')
        ->assertOk()
        ->assertExactJson(['data' => ['cardiology', 'dentist']]);
});

test('is public but still throttled like the other public routes', function () {
    $this->getJson('/api/doctors')->assertOk();
    $this->getJson('/api/doctors')->assertHeader('X-RateLimit-Limit', 60);
});
