<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every WhatsApp message a telecalling ticket sent, and whether the gateway accepted it (Telecalling decision TC4):
 * a failed message is shown on the call instead of being lost. CI3 kept no record.
 */
return new class extends Migration
{
    protected $connection = 'laravel';

    public function up(): void
    {
        Schema::create('call_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('call_id')->index();   // telecalling.call_id
            $table->string('purpose', 20);                 // logged, resolved, reopened
            $table->string('recipient', 20);               // caller, assignee, supervisor
            $table->string('mobile', 20);
            $table->boolean('sent');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('call_messages');
    }
};
