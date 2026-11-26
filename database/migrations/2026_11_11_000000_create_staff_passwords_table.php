<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Proper password hashes for password sign-in (lv_staff_passwords). CI3 stores staff.password as unsalted
 * md5 and stays the place where passwords are set; on a successful sign-in Laravel stores a bcrypt hash here
 * and uses it from then on. legacy_fingerprint (sha256 of staff.password at that moment) tells when the
 * password was changed in CI3, so the md5 is checked again and the hash replaced. The legacy table is not altered.
 */
return new class extends Migration
{
    protected $connection = 'laravel';

    public function up(): void
    {
        Schema::create('staff_passwords', function (Blueprint $table) {
            $table->unsignedBigInteger('staff_id')->primary(); // staff.staff_id
            $table->string('hash');                              // Hash::make (bcrypt)
            $table->char('legacy_fingerprint', 64);              // sha256(staff.password) when hashed
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_passwords');
    }
};
