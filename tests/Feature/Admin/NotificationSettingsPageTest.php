<?php

use App\Filament\Admin\Pages\NotificationSettings;
use App\Models\User;
use App\Support\NotificationSettings as Settings;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->staff = fn (string $role, string $phone) => User::forceCreate([
        'name' => $role, 'phone' => $phone, 'role' => $role, 'email' => "{$role}@example.test", 'password' => 'a-very-long-password',
    ]);
});

it('lets an admin change the reminder lead time', function () {
    $this->actingAs(($this->staff)('admin', '09120000061'));

    $this->get('/admin/notification-settings')->assertOk();

    Livewire::test(NotificationSettings::class)
        ->assertFormSet(['reminder_enabled' => true, 'reminder_minutes' => 120])
        ->fillForm(['reminder_enabled' => true, 'reminder_minutes' => 1440])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Settings::reminderMinutes())->toBe(1440);
});

it('rejects out of range values', function () {
    $this->actingAs(($this->staff)('admin', '09120000062'));

    Livewire::test(NotificationSettings::class)
        ->fillForm(['reminder_minutes' => 5])
        ->call('save')
        ->assertHasFormErrors(['reminder_minutes']);
});

it('is admin only', function () {
    $this->actingAs(($this->staff)('secretary', '09120000063'))
        ->get('/admin/notification-settings')->assertForbidden();
});
