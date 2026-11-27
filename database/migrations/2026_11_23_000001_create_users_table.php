<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            // ورود با شماره موبایل (فرمت نرمال‌شده، مثلاً 09123456789)
            $table->string('phone', 15)->unique();
            $table->string('email')->nullable()->unique();
            $table->string('password')->nullable(); // اگر فقط OTP دارید nullable بماند
            // admin | doctor | secretary | patient
            $table->string('role', 20)->default('patient')->index();
            $table->timestamp('phone_verified_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};