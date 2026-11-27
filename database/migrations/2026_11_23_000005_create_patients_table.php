<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            // nullable: منشی می‌تواند برای بیمار بدون حساب کاربری نوبت ثبت کند
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('national_code', 10)->nullable()->unique(); // کد ملی
            $table->string('phone', 15)->index();
            $table->date('birth_date')->nullable();
            $table->string('gender', 10)->nullable(); // male | female
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patients');
    }
};