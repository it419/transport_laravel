<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who resolved or reopened a telecalling ticket, when and with what note (Telecalling decision TC3). CI3 keeps only
 * telecalling.resolve (0/1); that column is still written so CI3 shows the same state. One row per action.
 */
return new class extends Migration
{
    protected $connection = 'laravel';

    public function up(): void
    {
        Schema::create('call_resolutions', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('call_id')->index();   // telecalling.call_id
            $table->boolean('resolved');                   // 1 = resolved, 0 = reopened
            $table->string('note', 500);
            $table->unsignedInteger('staff_id');           // staff.staff_id
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('call_resolutions');
    }
};
