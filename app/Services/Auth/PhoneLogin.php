<?php

namespace App\Services\Auth;

use App\Models\Patient;
use App\Models\User;
use App\Services\Otp\OtpException;
use Illuminate\Support\Facades\DB;

class PhoneLogin
{
    /** فقط بعد از تأیید موفق OTP صدا زده شود. */
    public function resolve(string $phone): User
    {
        return DB::transaction(function () use ($phone): User {
            $user = User::firstOrNew(['phone' => $phone]);

            if (! $user->exists) {
                $user->name = '';
                $user->role = 'patient';
            }

            if ($user->role === 'admin') {
                throw OtpException::notAllowed();
            }

            $user->phone_verified_at ??= now();
            $user->save();

            if ($user->role === 'patient') {
                $this->ensurePatient($user);
            }

            return $user;
        });
    }

    private function ensurePatient(User $user): void
    {
        if ($user->patient()->exists()) {
            return;
        }

        // پرونده‌ای که منشی بدون حساب ساخته، فقط وقتی دقیقاً یکی باشد وصل می‌شود
        $unlinked = Patient::query()
            ->whereNull('user_id')
            ->where('phone', $user->phone)
            ->lockForUpdate()
            ->limit(2)
            ->get();

        if ($unlinked->count() === 1) {
            $patient = $unlinked->first();
            $patient->update(['user_id' => $user->id]);

            if ($user->name === '') {
                $user->update(['name' => trim("{$patient->first_name} {$patient->last_name}")]);
            }

            return;
        }

        $user->patient()->create([
            'first_name' => '',
            'last_name' => '',
            'phone' => $user->phone,
        ]);
    }
}
