<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A broker's real mobile number (lv_broker_phones). The legacy brokers.mobile_number is an int(10) and cannot hold a
 * 10-digit number: MySQL keeps 2147483647 for every one (user decision 2026-11-18). The legacy column is still written,
 * so CI3 keeps working; Laravel shows the number from here.
 */
return new class extends Migration
{
    protected $connection = 'laravel';

    public function up(): void
    {
        Schema::create('broker_phones', function (Blueprint $table) {
            $table->unsignedInteger('broker_id')->primary(); // brokers.broker_id
            $table->string('mobile', 15)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('broker_phones');
    }
};
