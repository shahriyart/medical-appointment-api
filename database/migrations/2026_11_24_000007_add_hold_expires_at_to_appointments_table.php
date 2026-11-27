<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            /*
             * رزرو موقت (hold): نوبت با status = pending و hold_expires_at (UTC).
             * - pending با hold_expires_at در آینده  => slot را اشغال می‌کند
             * - pending با hold_expires_at گذشته     => منقضی است و slot را اشغال نمی‌کند
             * - pending با hold_expires_at = NULL     => رزرو دستی/منتظر تأیید؛ اشغال می‌کند
             * هنگام confirmed شدن، مقدار آن NULL شود.
             */
            $table->dateTime('hold_expires_at')->nullable()->after('status');
            $table->index(['status', 'hold_expires_at'], 'idx_appointments_hold');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropIndex('idx_appointments_hold');
            $table->dropColumn('hold_expires_at');
        });
    }
};
