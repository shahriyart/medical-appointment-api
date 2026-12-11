<?php

use App\Filament\Admin\Resources\Doctors\Pages\EditDoctor;
use App\Models\Doctor;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Storage::fake('doctor_photos');
    $this->actingAs(User::forceCreate([
        'name' => 'admin', 'phone' => '09120000072', 'role' => 'admin', 'email' => 'a@example.test', 'password' => 'a-very-long-password',
    ]));
    $this->doctor = Doctor::create([
        'user_id' => User::forceCreate(['name' => 'دکتر', 'phone' => '09120000073', 'role' => 'doctor'])->id,
        'specialty' => 'قلب', 'is_active' => true,
    ]);
});

it('stores an uploaded photo on the doctor_photos disk', function () {
    Livewire::test(EditDoctor::class, ['record' => $this->doctor->getRouteKey()])
        ->fillForm(['photo_path' => UploadedFile::fake()->image('me.jpg', 600, 600)])
        ->call('save')
        ->assertHasNoFormErrors();

    $path = $this->doctor->fresh()->photo_path;
    expect($path)->toBeString()->toEndWith('.jpg');
    Storage::disk('doctor_photos')->assertExists($path);
});

it('rejects non-image uploads', function () {
    Livewire::test(EditDoctor::class, ['record' => $this->doctor->getRouteKey()])
        ->fillForm(['photo_path' => UploadedFile::fake()->create('shell.php', 5, 'application/x-php')])
        ->call('save')
        ->assertHasFormErrors(['photo_path']);

    expect($this->doctor->fresh()->photo_path)->toBeNull();
});
