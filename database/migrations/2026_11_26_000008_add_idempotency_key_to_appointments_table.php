<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            // کلید در همان ردیف نوبت ذخیره می‌شود؛ پس ثبت آن با ثبت نوبت اتمیک است
            $table->string('idempotency_key', 64)->nullable()->after('hold_expires_at');
            $table->unique(['patient_id', 'idempotency_key'], 'uq_appointments_idempotency');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropUnique('uq_appointments_idempotency');
            $table->dropColumn('idempotency_key');
        });
    }
};
