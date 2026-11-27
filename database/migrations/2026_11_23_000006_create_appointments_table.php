<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('doctor_id')->constrained()->restrictOnDelete();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();

            $table->dateTime('starts_at');
            $table->dateTime('ends_at');

            // pending | confirmed | cancelled | completed | no_show
            $table->string('status', 20)->default('pending');
            $table->text('notes')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();

            /*
             * ستون generated برای جلوگیری از دابل‌بوکینگ:
             * - برای نوبت‌های فعال (pending / confirmed) مقدار 1 دارد
             * - برای بقیه NULL است؛ و در MySQL ایندکس یونیک چند NULL را مجاز می‌داند
             *   پس نوبت لغوشده، slot را آزاد می‌کند و می‌توان دوباره آن را رزرو کرد.
             * storedAs به‌جای virtualAs برای سازگاری بیشتر با MySQL/MariaDB هاست‌های اشتراکی.
             */
            $table->unsignedTinyInteger('active_slot')
                ->nullable()
                // CASE به‌جای IF تا روی MySQL، MariaDB و SQLite (تست‌ها) یکسان کار کند
                ->storedAs("CASE WHEN status IN ('pending','confirmed') THEN 1 ELSE NULL END");

            $table->timestamps();

            // ضد دابل‌بوکینگ: برای یک پزشک و یک زمان شروع فقط یک نوبت فعال
            $table->unique(['doctor_id', 'starts_at', 'active_slot'], 'uq_appointments_no_double_booking');

            $table->index(['doctor_id', 'starts_at']);
            $table->index(['patient_id', 'starts_at']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointments');
    }
};
