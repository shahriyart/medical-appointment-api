<?php

namespace Tests;

use App\Models\Doctor;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class BookingFixtures
{
    /** پزشک با برنامه‌ی هر روز هفته، 09:00 تا 17:00، اسلات ۳۰ دقیقه‌ای */
    public static function doctor(): Doctor
    {
        $user = User::factory()->create(['role' => 'doctor']);
        $doctor = Doctor::create(['user_id' => $user->id, 'specialty' => 'general', 'is_active' => true]);

        DB::table('doctor_schedules')->insert(array_map(fn (int $day) => [
            'doctor_id' => $doctor->id,
            'day_of_week' => $day,
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
            'slot_minutes' => 30,
            'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ], range(0, 6)));

        return $doctor;
    }

    public static function patient(): Patient
    {
        $user = User::factory()->create();

        return Patient::create([
            'user_id' => $user->id,
            'first_name' => 'Ali',
            'last_name' => 'Test',
            'phone' => $user->phone,
        ]);
    }

    /** ساعت تهران در N روز بعد، به UTC */
    public static function startUtc(string $time = '09:00', int $daysAhead = 4): CarbonImmutable
    {
        return CarbonImmutable::now('Asia/Tehran')->addDays($daysAhead)->setTimeFromTimeString($time)->utc();
    }
}
