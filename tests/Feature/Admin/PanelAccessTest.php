<?php

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->staff = fn (string $role, string $phone) => User::forceCreate([
        'name' => $role, 'phone' => $phone, 'role' => $role, 'email' => "{$role}@example.test", 'password' => 'a-very-long-password',
    ]);
});

it('lets only admin and secretary into the panel', function (string $role, bool $allowed) {
    $user = ($this->staff)($role, '09120000001');

    expect($user->canAccessPanel(Filament::getPanel('admin')))->toBe($allowed);
})->with([['admin', true], ['secretary', true], ['doctor', false], ['patient', false]]);

it('redirects guests to login', function () {
    $this->get('/admin')->assertRedirect();
});

it('forbids patients and doctors', function (string $role) {
    $this->actingAs(($this->staff)($role, '09120000002'))->get('/admin')->assertForbidden();
})->with(['patient', 'doctor']);

it('shows the panel to a secretary but hides admin-only resources', function () {
    $this->actingAs(($this->staff)('secretary', '09120000003'));

    $this->get('/admin')->assertOk();
    $this->get('/admin/patients')->assertOk();
    $this->get('/admin/doctors')->assertForbidden();
    $this->get('/admin/users')->assertForbidden();
});

it('lets an admin open every resource', function () {
    $this->actingAs(($this->staff)('admin', '09120000004'));

    foreach (['/admin/patients', '/admin/doctors', '/admin/users'] as $url) {
        $this->get($url)->assertOk();
    }
});

it('redirects guests to the panel login page', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
    $this->get('/admin/login')->assertOk();
});
