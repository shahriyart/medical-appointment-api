<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $name = env('ADMIN_NAME');
        $email = env('ADMIN_EMAIL');
        $phone = env('ADMIN_PHONE');
        $password = env('ADMIN_PASSWORD');

        if (!$name || !$email || !$phone || !$password) {
            throw new RuntimeException('Admin environment variables are missing.');
        }

        if (strlen($password) < 12) {
            throw new RuntimeException('Admin password must be at least 12 characters.');
        }

        User::updateOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'phone' => $phone,
                'password' => Hash::make($password),
                'role' => 'admin',
            ]
        );
    }
}