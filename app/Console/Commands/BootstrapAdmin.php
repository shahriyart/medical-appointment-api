<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class BootstrapAdmin extends Command
{
    protected $signature = 'admin:bootstrap';

    protected $description = 'ساخت اولین ادمین از ADMIN_* در .env (اگر ادمینی وجود داشته باشد کاری نمی‌کند)';

    public function handle(): int
    {
        if (User::where('role', 'admin')->exists()) {
            $this->info('An admin already exists. Nothing to do.');

            return self::SUCCESS;
        }

        $c = config('staff.bootstrap_admin');
        $c['phone'] = PhoneNumber::normalize((string) $c['phone']);

        $v = Validator::make($c, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'phone' => ['required', 'unique:users,phone'],
            'password' => ['required', 'string', 'min:12'],
        ]);

        if ($v->fails()) {
            foreach ($v->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = new User($v->validated());
        $user->forceFill(['role' => 'admin', 'phone_verified_at' => now()])->save();

        $this->info('Admin created. Remove ADMIN_* from .env now.');

        return self::SUCCESS;
    }
}
