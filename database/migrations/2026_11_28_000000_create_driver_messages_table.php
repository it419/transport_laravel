<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Driver Management's WhatsApp to the academy principal when a contract driver is assigned (decision DR2): written in
 * the assignment's transaction, sent in the background by driver:send-messages (every minute). Each row keeps the text
 * as queued and whether it went; a failed one is shown on the driver's page and can be sent again. CI3 kept no record.
 */
return new class extends Migration
{
    protected $connection = 'laravel';

    public function up(): void
    {
        Schema::create('driver_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('driver_id')->index();          // driver.driver_id
            $table->unsignedInteger('vehicle_id');                  // the vehicle the driver was put on
            $table->string('kind', 20);                             // assigned
            $table->string('mobile', 20);                           // the principal's number (sim_assign designation 2)
            $table->text('body');
            $table->unsignedTinyInteger('status')->default(0)->index(); // 0 waiting, 1 sending, 2 sent, 3 failed
            $table->string('note', 120)->nullable();
            $table->unsignedInteger('created_by');
            $table->timestamp('created_at');
            $table->timestamp('sent_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('driver_messages');
    }
};
