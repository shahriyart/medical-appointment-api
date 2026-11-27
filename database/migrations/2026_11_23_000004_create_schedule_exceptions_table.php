<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // استثناها: مرخصی/تعطیلی (off) یا ساعت کاری متفاوت در یک تاریخ مشخص (custom)
        Schema::create('schedule_exceptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('doctor_id')->constrained()->cascadeOnDelete();
            $table->date('date'); // میلادی؛ تبدیل به جلالی در لایه‌ی نمایش
            $table->string('type', 10)->default('off'); // off | custom
            // برای off: هر دو null = کل روز تعطیل؛ برای custom: بازه‌ی جایگزین
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->string('reason')->nullable();
            $table->timestamps();

            $table->index(['doctor_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('schedule_exceptions');
    }
};