<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One-time login codes issued by the Laravel login (lv_login_otps). Kept apart from the legacy
 * staff.login_otp column so CI3's unthrottled login can never be used to guess a Laravel code,
 * and so codes can be hashed, expire, and count failed attempts.
 */
return new class extends Migration
{
    protected $connection = 'laravel';

    public function up(): void
    {
        Schema::create('login_otps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('staff_id')->index(); // staff.staff_id
            $table->char('code_hash', 64);                   // HMAC-SHA256(code, APP_KEY)
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->dateTime('expires_at');
            $table->dateTime('consumed_at')->nullable();
            $table->dateTime('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_otps');
    }
};
