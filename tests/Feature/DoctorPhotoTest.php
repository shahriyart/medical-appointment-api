<?php

use App\Models\Doctor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('doctor_photos');
    $this->doctor = Doctor::create([
        'user_id' => User::forceCreate(['name' => 'دکتر عکس', 'phone' => '09120000071', 'role' => 'doctor'])->id,
        'specialty' => 'قلب', 'is_active' => true,
    ]);
});

it('returns a null photo_url when there is no photo', function () {
    $this->getJson("/api/doctors/{$this->doctor->id}")->assertOk()->assertJsonPath('data.photo_url', null);
});

it('returns an absolute photo_url in the list and detail', function () {
    $this->doctor->update(['photo_path' => 'abc.jpg']);

    // Storage::fake آدرس دیسک را عوض می‌کند؛ فقط نام فایل و پر بودن مقدار را می‌سنجیم
    expect($this->getJson('/api/doctors')->assertOk()->json('data.0.photo_url'))->toEndWith('/abc.jpg');
    expect($this->getJson("/api/doctors/{$this->doctor->id}")->json('data.photo_url'))->toEndWith('/abc.jpg');
});

it('deletes the old file when the photo is replaced or removed', function () {
    Storage::disk('doctor_photos')->put('old.jpg', 'x');
    Storage::disk('doctor_photos')->put('new.jpg', 'y');
    $this->doctor->update(['photo_path' => 'old.jpg']);

    $this->doctor->update(['photo_path' => 'new.jpg']);
    Storage::disk('doctor_photos')->assertMissing('old.jpg');
    Storage::disk('doctor_photos')->assertExists('new.jpg');

    $this->doctor->update(['photo_path' => null]);
    Storage::disk('doctor_photos')->assertMissing('new.jpg');
});

it('keeps the file when other fields change', function () {
    Storage::disk('doctor_photos')->put('keep.jpg', 'x');
    $this->doctor->update(['photo_path' => 'keep.jpg']);

    $this->doctor->update(['bio' => 'تغییر']);

    Storage::disk('doctor_photos')->assertExists('keep.jpg');
});

it('serves photos from the public uploads folder', function () {
    // بدون DOCTOR_PHOTOS_PATH پیش‌فرض، پوشه‌ی public پروژه است
    putenv('DOCTOR_PHOTOS_PATH');
    unset($_ENV['DOCTOR_PHOTOS_PATH'], $_SERVER['DOCTOR_PHOTOS_PATH']);
    $config = require config_path('filesystems.php');

    expect($config['disks']['doctor_photos']['root'])->toBe(public_path('uploads/doctors'))
        ->and($config['disks']['doctor_photos']['url'])->toEndWith('/uploads/doctors');
});
