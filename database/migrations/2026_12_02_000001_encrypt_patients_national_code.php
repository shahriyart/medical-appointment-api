<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// هنوز هیچ کد ملی‌ای ذخیره نشده؛ اگر داده دارید، قبل از اجرا خودتان منتقل کنید.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->dropUnique(['national_code']);
        });

        Schema::table('patients', function (Blueprint $table) {
            $table->dropColumn('national_code');
        });

        Schema::table('patients', function (Blueprint $table) {
            $table->text('national_code_encrypted')->nullable();
            $table->char('national_code_hash', 64)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->dropUnique(['national_code_hash']);
        });

        Schema::table('patients', function (Blueprint $table) {
            $table->dropColumn(['national_code_encrypted', 'national_code_hash']);
            $table->string('national_code', 10)->nullable()->unique();
        });
    }
};
